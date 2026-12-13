<?php

namespace App\Livewire;

use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Services\WizardOptions;
use App\Support\ReserveSearch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;

class Home extends Component
{
    #[Url(as: 'island')]
    public ?string $islandSlug = null;

    public ?int $originId = null;
    public ?int $destinationId = null;
    public string $tripType = 'round';
    public ?string $departDate = null;
    public ?string $returnDate = null;
    /** true เฉพาะเมื่อผู้ใช้แก้ช่องวันกลับเองจริง (updatedReturnDate ถูกเรียกจากฝั่งเบราว์เซอร์ ไม่ใช่เมื่อโค้ดตั้งค่าให้) */
    public bool $returnTouched = false;
    public int $adults = 2;
    public int $children = 0;
    /** อายุเด็กรายคน ยาวเท่า $children ('' = ยังไม่ได้เลือก) */
    public array $childAges = [];
    /** เด็กรายคน (index ตรงกับ $childAges) ที่ลูกค้าติ๊ก "ซื้อที่นั่ง" (ไม่มีการติ๊กอัตโนมัติ) */
    public array $childBuy = [];
    /** เปิดดูเส้นทางอื่นของเกาะ (ท่าอื่น) ใต้ตารางเรือ ไม่เก็บใน URL และไม่ส่งไป /reserve */
    public bool $showOtherRoutes = false;

    public function mount(): void
    {
        // กลับมาจากปุ่ม "แก้ไข" ของ /reserve (หรือลิงก์ที่มี query): เติมค่าที่เคยเลือกไว้ อ่านครั้งเดียวตอนเปิด
        // หน้าเว็บล้าง query ออกจาก URL ทันทีหลังโหลด (x-init ใน home.blade.php) refresh ครั้งต่อไปจึงได้ค่าเริ่มต้น เหลือไว้เฉพาะ ?island
        $this->applySearch(ReserveSearch::fromQuery(request()->query(), app(WizardOptions::class)));
        $island = $this->island();
        $this->islandSlug = $island?->slug;
        // วันตั้งต้น = วันแรกที่มีรอบเปิดขายและยังไม่ออกเดินทาง (ไม่มีรอบเลย = ว่าง ให้ลูกค้าเลือกเอง)
        $this->departDate ??= $this->firstBookableDate($island);
        $this->returnDate ??= $this->departDate ? Carbon::parse($this->departDate)->addDay()->toDateString() : null;
        $this->syncRoute($this->originId, $this->destinationId);
    }

    private function applySearch(?ReserveSearch $search): void
    {
        if (! $search) {
            return;
        }
        $this->islandSlug = $search->route->island?->slug ?? $this->islandSlug;
        $this->originId = $search->route->origin_port_id;
        $this->destinationId = $search->route->destination_port_id;
        $this->tripType = $search->tripType;
        $this->departDate = $search->date;
        $this->returnDate = $search->ret;
        $this->returnTouched = $search->ret !== null;
        $this->adults = $search->adults;
        $this->children = count($search->childAges);
        $this->childAges = array_map('strval', $search->childAges);
        $this->childBuy = array_fill_keys($search->childBuy, true);
    }

    /**
     * สถานะเด็กรายคนจาก plan() ตัวเดียวกับที่ /reserve ใช้ (เด็กที่ยังไม่เลือกอายุข้ามไป)
     *
     * @return array{statuses: array<int, string>, bought: list<int>, start: int}
     *   statuses: index เด็ก (ที่เลือกอายุแล้ว) → lap|bought|auto|child|adult, bought: index ที่ลูกค้าติ๊กเองและใช้ได้จริง
     */
    private function childPlan(): array
    {
        $calc = app(\App\Services\PriceCalculator::class);
        $known = [];
        foreach ($this->childAges as $i => $age) {
            if (is_numeric($age) && (int) $age >= 0) {
                $known[(int) $i] = (int) $age;
            }
        }
        $order = array_keys($known);
        $ages = array_values($known);
        $ticked = [];
        foreach ($order as $pos => $i) {
            if (! empty($this->childBuy[$i])) {
                $ticked[] = $pos;
            }
        }
        $valid = $calc->validBuy($ages, $ticked);
        $plan = $calc->plan($this->adults, $ages, $valid);

        return [
            'statuses' => array_combine($order, $plan->childStatuses) ?: [],
            'bought' => array_map(fn (int $pos) => $order[$pos], $valid),
            'start' => $plan->startAge,
        ];
    }

    private function maxPassengers(): int
    {
        return max(1, (int) config('ferry.max_passengers'));
    }

    public function addAdult(): void
    {
        if ($this->adults + $this->children < $this->maxPassengers()) {
            $this->adults++;
        }
    }

    public function removeAdult(): void
    {
        $this->adults = max(1, $this->adults - 1);
    }

    public function addChild(): void
    {
        if ($this->adults + $this->children < $this->maxPassengers()) {
            $this->children++;
            $this->childAges[] = '';
        }
    }

    public function removeChild(): void
    {
        if ($this->children > 0) {
            $this->children--;
            array_pop($this->childAges);
            unset($this->childBuy[$this->children]);
        }
    }

    /** วันที่ (Y-m-d) ของรอบเปิดขายที่ใกล้ที่สุดที่ยังไม่ออกเดินทางในเส้นทางที่เปิดของเกาะนี้ ไม่มี = null */
    private function firstBookableDate(?Island $island): ?string
    {
        if (! $island) {
            return null;
        }
        $next = Trip::where('status', 'open')->where('departs_at', '>', now())
            ->whereHas('route', fn ($q) => $q->where('is_active', true)->where('island_id', $island->id))
            ->min('departs_at');

        return $next ? Carbon::parse($next)->toDateString() : null;
    }

    /** เกาะที่เลือกอยู่ (ถ้าไม่มีหรือปิดอยู่ ใช้เกาะแรกที่เปิดให้บริการ) */
    private function island(): ?Island
    {
        return Island::where('is_active', true)->where('slug', $this->islandSlug)->first()
            ?? Island::where('is_active', true)->orderBy('sort_order')->orderBy('id')->first();
    }

    private function routesFor(?Island $island): Collection
    {
        return $island
            ? Route::with(['origin', 'destination'])->where('is_active', true)->where('island_id', $island->id)->get()
            : collect();
    }

    /**
     * สลับเกาะ: เก็บวันที่ จำนวนคน และต้นทางเดิมไว้ ถ้ายังมีเส้นทางไปเกาะที่เลือก
     */
    public function selectIsland(string $slug): void
    {
        $this->islandSlug = $slug;
        $this->showOtherRoutes = false;
        $this->syncRoute($this->originId, $this->destinationId);
    }

    /**
     * เปลี่ยนวันไป: ถ้าผู้ใช้ยังไม่แตะช่องวันกลับ ให้วันกลับ = วันไป+1 เสมอ (ไม่เกินวันสุดท้ายที่จองได้)
     * ถ้าแตะแล้ว (รวมค่าที่มากับปุ่ม "แก้ไข") ไม่เขียนทับ ยกเว้นว่างหรือก่อนวันไป จึงขยับเป็นวันไป+1
     */
    public function updatedDepartDate(): void
    {
        $this->syncReturnDate();
    }

    /** ผู้ใช้เลือก/พิมพ์วันกลับเอง (Livewire เรียก hook นี้เฉพาะเมื่อค่ามาจากเบราว์เซอร์) */
    public function updatedReturnDate(): void
    {
        $this->returnTouched = true;
    }

    public function updatedTripType(): void
    {
        $this->syncReturnDate();
    }

    private function syncReturnDate(): void
    {
        if ($this->tripType !== 'round') {
            return;
        }
        try {
            $depart = $this->departDate ? Carbon::createFromFormat('!Y-m-d', $this->departDate) : null;
            $return = $this->returnDate ? Carbon::createFromFormat('!Y-m-d', $this->returnDate) : null;
        } catch (\Throwable) {
            return; // รูปแบบวันที่ผิด ปล่อยให้ validate() ใน search() ตอบ
        }
        if (! $depart) {
            return;
        }
        if (! $this->returnTouched) {
            // ยังไม่เคยเลือกวันกลับเอง: วันไป+1 เสมอ แต่ไม่เกินวันสุดท้ายที่จองได้
            $this->returnDate = $depart->copy()->addDay()->min(ReserveSearch::lastBookableDate())->toDateString();
        } elseif (! $return || $return->lt($depart)) {
            // เลือกเองแล้ว: คงค่า ขยับเฉพาะเมื่อว่างหรือวันไปเลยวันกลับ (กฎเดิม)
            $this->returnDate = $depart->copy()->addDay()->toDateString();
        }
    }

    public function updatedOriginId(): void
    {
        $this->syncRoute($this->originId, $this->destinationId);
    }

    /** กลับทิศทาง ต้นทาง ⇄ ปลายทาง (เมื่อมีเส้นทางย้อนกลับ) */
    public function swap(): void
    {
        $exists = $this->routesFor($this->island())
            ->contains(fn ($r) => $r->origin_port_id === $this->destinationId && $r->destination_port_id === $this->originId);
        if ($exists) {
            [$this->originId, $this->destinationId] = [$this->destinationId, $this->originId];
        }
    }

    private function syncRoute(?int $keepOrigin, ?int $keepDestination): void
    {
        $routes = $this->routesFor($this->island());
        $origin = $keepOrigin && $routes->contains('origin_port_id', $keepOrigin)
            ? $keepOrigin
            : ($routes->first(fn ($r) => $r->origin->island_id === null) ?? $routes->first())?->origin_port_id;

        $dests = $routes->where('origin_port_id', $origin)->pluck('destination_port_id');
        $this->originId = $origin;
        $this->destinationId = $keepDestination && $dests->contains($keepDestination) ? $keepDestination : $dests->first();
    }

    public function search()
    {
        $lastDay = ReserveSearch::lastBookableDate();
        $badDate = 'รูปแบบวันที่ไม่ถูกต้อง กรุณาเลือกวันจากปฏิทิน';
        $tooFar = 'จองล่วงหน้าได้ไม่เกิน '.(int) config('ferry.booking_max_advance_days').' วัน (ถึง '.date_numeric($lastDay).')';
        $lastDay = $lastDay->toDateString();

        $this->validate([
            'originId' => 'required|integer',
            'destinationId' => 'required|integer|different:originId',
            'tripType' => 'required|in:oneway,round',
            // รูปแบบ Y-m-d เท่านั้น (เหมือนที่ /reserve ยอมรับ) และไม่เกินวันสุดท้ายที่จองได้ (ReserveSearch::lastBookableDate จุดเดียวกับ /reserve)
            'departDate' => ['bail', 'required', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.$lastDay],
            'returnDate' => ['bail', 'exclude_unless:tripType,round', 'required', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d', 'after_or_equal:departDate', 'before_or_equal:'.$lastDay],
            'adults' => 'required|integer|min:1|max:'.config('ferry.max_passengers'),
            'children' => 'required|integer|min:0|max:'.(config('ferry.max_passengers') - 1),
            'childAges' => 'array|size:'.max(0, $this->children),
            'childAges.*' => 'required|integer|min:0|max:'.config('ferry.child_max_age'),
        ], [
            'childAges.*.required' => 'เลือกอายุเด็กให้ครบทุกคน',
            'childAges.*.integer' => 'เลือกอายุเด็กให้ครบทุกคน',
            'childAges.*.max' => 'อายุเด็กต้องไม่เกิน '.config('ferry.child_max_age').' ปี (อายุมากกว่านั้นนับเป็นผู้ใหญ่)',
            'departDate.after_or_equal' => 'เลือกวันเดินทางตั้งแต่วันนี้เป็นต้นไป',
            'returnDate.after_or_equal' => 'วันกลับต้องไม่ก่อนวันไป',
            'departDate.regex' => $badDate,
            'departDate.date_format' => $badDate,
            'returnDate.regex' => $badDate,
            'returnDate.date_format' => $badDate,
            'departDate.before_or_equal' => $tooFar,
            'returnDate.before_or_equal' => $tooFar,
            'destinationId.different' => 'ต้นทางและปลายทางต้องไม่ใช่ท่าเดียวกัน',
        ]);

        if ($this->adults + $this->children > $this->maxPassengers()) {
            $this->addError('adults', 'จองได้ไม่เกิน '.$this->maxPassengers().' คนต่อครั้ง');

            return;
        }

        $route = Route::where('origin_port_id', $this->originId)->where('destination_port_id', $this->destinationId)->where('is_active', true)->first();
        if (! $route) {
            $this->addError('destinationId', 'ยังไม่มีเส้นทางนี้');

            return;
        }
        if ($this->tripType === 'round' && ! $route->reverse()) {
            $this->addError('tripType', 'เส้นทางนี้ยังไม่มีเที่ยวกลับ เลือกเที่ยวเดียวแทน');

            return;
        }

        $query = array_filter([
            'origin' => $this->originId, 'dest' => $this->destinationId, 'type' => $this->tripType,
            'date' => $this->departDate, 'ret' => $this->tripType === 'round' ? $this->returnDate : null,
            'adults' => $this->adults, 'children' => $this->children,
            'ages' => implode(',', array_map('intval', $this->childAges)),
        ]);
        // เด็กเล็กที่ลูกค้าติ๊กซื้อที่นั่ง ใส่นอก array_filter เพราะ "0" (เด็กคนแรก) เป็นค่าจริง
        if ($bought = $this->childPlan()['bought']) {
            $query['buy'] = implode(',', $bought);
        }

        return $this->redirectRoute('reserve', $query);
    }

    public function toggleOtherRoutes(): void
    {
        $this->showOtherRoutes = ! $this->showOtherRoutes;
    }

    /** วันที่ Y-m-d ที่มีอยู่จริง ไม่งั้น null (ตารางเรือไม่เดาวันอื่นให้) */
    private function validDate(?string $d): ?string
    {
        if (! $d || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $d;
    }

    /**
     * ตารางเรือ (ดูอย่างเดียว): ขาไป = เส้นทางที่ค้นหาในวันไป, ขากลับ = เส้นทางย้อนกลับในวันกลับ (เฉพาะไป-กลับ)
     * เส้นทางอื่นของเกาะ (ท่าอื่น) โหลดรอบเมื่อกดดูเท่านั้น รอบทั้งหมดดึงด้วย query เดียว ไม่ข้ามไปวันอื่นเมื่อวันนั้นไม่มีรอบ
     *
     * @return array{columns: array<string, array<string, mixed>>, otherCount: int}
     */
    private function schedule(?Island $island, Collection $routes, ?Route $route): array
    {
        if (! $island || ! $route) {
            return ['columns' => [], 'otherCount' => 0];
        }
        $side = $route->origin->island_id; // ฝั่งของท่าต้นทางที่เลือก (null = ท่าบนฝั่ง)
        $back = $routes->first(fn ($r) => $r->origin_port_id === $route->destination_port_id && $r->destination_port_id === $route->origin_port_id);

        $cols = [
            'out' => [
                'title' => 'ขาไป', 'date' => $this->validDate($this->departDate), 'primary' => $route,
                'others' => $routes->filter(fn ($r) => $r->origin->island_id === $side && $r->id !== $route->id)->values(),
            ],
        ];
        if ($this->tripType === 'round') {
            $cols['back'] = [
                'title' => 'ขากลับ', 'date' => $this->validDate($this->returnDate), 'primary' => $back,
                'others' => $routes->filter(fn ($r) => $r->origin->island_id !== $side && $r->id !== $back?->id)->values(),
            ];
        }
        $otherCount = (int) collect($cols)->sum(fn ($c) => $c['others']->count());

        $ids = collect($cols)->flatMap(fn ($c) => array_merge(
            $c['primary'] ? [$c['primary']->id] : [],
            $this->showOtherRoutes ? $c['others']->pluck('id')->all() : [],
        ))->unique()->values();
        $dates = collect($cols)->pluck('date')->filter()->unique()->values();

        $trips = ($ids->isEmpty() || $dates->isEmpty()) ? collect() : Trip::whereIn('route_id', $ids)
            ->where('status', 'open')->where('departs_at', '>', now())
            ->where(function ($q) use ($dates) {
                foreach ($dates as $d) {
                    $q->orWhereDate('departs_at', $d);
                }
            })
            ->orderBy('departs_at')->get()->groupBy('route_id');

        $block = fn (Route $r, ?string $date) => [
            'route' => $r,
            'trips' => $date ? ($trips[$r->id] ?? collect())->filter(fn ($t) => $t->departs_at->toDateString() === $date)->values() : collect(),
        ];
        foreach ($cols as $key => $c) {
            $cols[$key]['primary'] = $c['primary'] ? $block($c['primary'], $c['date']) : null;
            $cols[$key]['others'] = $this->showOtherRoutes ? $c['others']->map(fn ($r) => $block($r, $c['date']))->all() : [];
        }

        return ['columns' => $cols, 'otherCount' => $otherCount];
    }

    public function render()
    {
        // ที่นั่งของการจองที่หมดเวลาถูกคืนก่อนแสดงจำนวนที่นั่ง (ไม่เกิน 1 ครั้ง/นาที ไม่ต้องรอ cron)
        app(\App\Services\BookingService::class)->expireDueThrottled();
        $island = $this->island();
        $routes = $this->routesFor($island);

        $originPorts = $routes->pluck('origin')->unique('id')->values();
        $destPorts = $routes->where('origin_port_id', $this->originId)->pluck('destination')->unique('id')->values();
        $route = $routes->first(fn ($r) => $r->origin_port_id === $this->originId && $r->destination_port_id === $this->destinationId);

        $schedule = $this->schedule($island, $routes, $route);

        $guidePorts = $routes->flatMap(fn ($r) => [$r->origin, $r->destination])->unique('id')->values();
        $childPlan = $this->childPlan();

        return view('livewire.home', [
            'chargeStart' => \App\Support\FerrySettings::childChargeStartAge(),
            'childStatuses' => $childPlan['statuses'],
            'island' => $island,
            'islands' => Island::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(),
            'originPorts' => $originPorts,
            'destPorts' => $destPorts,
            'route' => $route,
            'schedule' => $schedule,
            // เพดานวันที่เลือกได้ = ค่าเดียวกับที่ /reserve ใช้ (ReserveSearch: booking_max_advance_days)
            'maxDate' => ReserveSearch::lastBookableDate()->toDateString(),
            'childMaxAge' => (int) config('ferry.child_max_age'),
            'guidePorts' => $guidePorts,
        ])->layout('layouts::app', ['title' => ($island?->headline_text ?? 'จองเรือไปเกาะ').' — เรือไปเกาะ']);
    }
}
