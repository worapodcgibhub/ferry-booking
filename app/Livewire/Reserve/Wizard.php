<?php

namespace App\Livewire\Reserve;

use App\Models\Route;
use App\Models\Trip;
use App\Services\WizardOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Wizard จองเรือแบบใหม่ (ขั้น 1–3): 1 เลือกข้อมูลเรือ, 2 วันและรอบขาไป, 3 วันและรอบขากลับ (เฉพาะไป-กลับ)
 * ค่าทั้งหมดอยู่ใน state ของคอมโพเนนต์ ย้อนกลับแล้วค่าไม่หาย ทุกขั้นตรวจฝั่งเซิร์ฟเวอร์ก่อนไปต่อ
 */
class Wizard extends Component
{
    /** หน้าจอของ wizard ทั้ง flow ตามประเภทการเดินทาง (เลขขั้น = ตำแหน่งในรายการนี้) */
    private const SCREENS = [
        'round' => ['boat', 'outbound', 'return', 'passengers', 'summary', 'sent'],
        'oneway' => ['boat', 'outbound', 'passengers', 'summary', 'sent'],
    ];

    /** สีของป้ายขั้นผูกกับหน้าจอ ไม่ใช่ตำแหน่ง */
    private const TONES = [
        'boat' => 'blue', 'outbound' => 'green', 'return' => 'green',
        'passengers' => 'green', 'summary' => 'orange', 'sent' => 'purple',
    ];

    /** step 4 = หน้าข้อมูลผู้โดยสาร (ยังเป็นหน้าพักรอขั้นถัดไปของการพัฒนา) */
    private const STEP_SCREEN = [1 => 'boat', 2 => 'outbound', 3 => 'return', 4 => 'passengers'];

    private const TITLES = [
        'boat' => 'เลือกข้อมูลเรือ', 'outbound' => 'เลือกวันและรอบขาไป',
        'return' => 'เลือกวันและรอบขากลับ', 'passengers' => 'ข้อมูลผู้โดยสาร',
    ];

    public int $step = 1;
    public string $tripType = 'round';

    public ?int $outPortId = null;
    public ?int $outIslandId = null;
    public ?int $retIslandId = null;
    public ?int $retPortId = null;
    /** true เมื่อผู้ใช้เลือกเกาะขากลับเอง (จากนั้นไม่ตามเกาะปลายทางขาไปแล้ว) */
    public bool $retIslandTouched = false;

    /** วันที่เก็บเป็น ISO (Y-m-d ค.ศ.) ตามเวลาไทย ส่วนหน้าจอแสดง พ.ศ. */
    public ?string $outDate = null;
    public ?string $retDate = null;
    /** true เมื่อผู้ใช้เลือกวันกลับเอง (จากนั้นวันกลับไม่ตามวันไปแล้ว ยกเว้นเมื่อก่อนวันไป) */
    public bool $retDateTouched = false;

    public ?int $outTripId = null;
    public ?int $retTripId = null;

    public function mount(): void
    {
        $this->outPortId = $this->opts()->originPorts()->first()?->id;
        $this->syncOutIsland();
        $this->outDate = today()->toDateString();
        $this->retDate = $this->outDate;
    }

    // ---------- ขั้น 1: ตัวเลือกต้องตรงกับเส้นทางจริง ----------

    /** เส้นทางก่อนผู้ใช้เปลี่ยนตัวเลือกขั้น 1 (ใช้ภายในคำขอเดียว ไม่เก็บใน state) */
    protected ?array $routesBefore = null;

    public function updating(string $name): void
    {
        if (in_array($name, ['outPortId', 'outIslandId', 'retIslandId', 'retPortId'], true)) {
            $this->routesBefore = [$this->outboundRoute()?->id, $this->returnRoute()?->id];
        }
    }

    public function updatedOutPortId(): void
    {
        $this->syncOutIsland();
        $this->clearTripsOfChangedRoutes();
    }

    public function updatedOutIslandId(): void
    {
        $this->syncReturnFromOutbound();
        $this->clearTripsOfChangedRoutes();
    }

    public function updatedRetIslandId(): void
    {
        $this->retIslandTouched = true;
        $this->syncRetPort();
        $this->clearTripsOfChangedRoutes();
    }

    public function updatedRetPortId(): void
    {
        $this->clearTripsOfChangedRoutes();
    }

    /** ถ้าเส้นทางของขาใดเปลี่ยน ให้ล้างรอบที่เลือกไว้ของขานั้น (เส้นทางเดิมคงรอบไว้) */
    private function clearTripsOfChangedRoutes(): void
    {
        [$out, $ret] = $this->routesBefore ?? [null, null];
        if ($this->outboundRoute()?->id !== $out) {
            $this->outTripId = null;
        }
        if ($this->returnRoute()?->id !== $ret) {
            $this->retTripId = null;
        }
    }

    public function updatedTripType(): void
    {
        $this->tripType = $this->tripType === 'oneway' ? 'oneway' : 'round';
    }

    private function syncOutIsland(): void
    {
        $islands = $this->opts()->islandsFrom($this->outPortId);
        if (! $islands->contains('id', $this->outIslandId)) {
            $this->outIslandId = $islands->first()?->id;
        }
        $this->syncReturnFromOutbound();
    }

    /** ขากลับเริ่มต้น = จากเกาะปลายทางขาไป กลับเข้าท่าต้นทางขาไป (ถ้าผู้ใช้ยังไม่เลือกเกาะขากลับเอง) */
    private function syncReturnFromOutbound(): void
    {
        if (! $this->retIslandTouched) {
            $this->retIslandId = $this->outIslandId;
            $this->retPortId = null;
        }
        $this->syncRetPort();
    }

    private function syncRetPort(): void
    {
        $ports = $this->opts()->portsFromIsland($this->retIslandId);
        if ($ports->contains('id', $this->retPortId)) {
            return;
        }
        $this->retPortId = $ports->contains('id', $this->outPortId) ? $this->outPortId : $ports->first()?->id;
    }

    // ---------- ขั้น 2–3: วันที่และรอบเรือ ----------

    public function updatedOutDate(): void
    {
        $this->outTripId = null;
        $out = $this->parseDate($this->outDate);
        $ret = $this->parseDate($this->retDate);
        // วันกลับตามวันไปจนกว่าผู้ใช้เลือกเอง และต้องไม่ก่อนวันไปเสมอ
        if ($out && (! $this->retDateTouched || ! $ret || $ret->lt($out)) && $this->retDate !== $this->outDate) {
            $this->retDate = $this->outDate;
            $this->retTripId = null;
        }
    }

    public function updatedRetDate(): void
    {
        $this->retDateTouched = true;
        $this->retTripId = null;
    }

    public function pickOutbound(int $tripId): void
    {
        $this->resetErrorBag('outTripId');
        $trip = Trip::find($tripId);
        if ($error = $this->tripError($trip, $this->outboundRoute(), $this->outDate)) {
            $this->addError('outTripId', $error);

            return;
        }
        $this->outTripId = $trip->id;
        // รอบกลับที่เลือกไว้แล้วไม่ทันรอบขาไปใหม่ ต้องเลือกใหม่
        if ($this->retTripId && $this->returnTimingError(Trip::find($this->retTripId), $trip)) {
            $this->retTripId = null;
        }
    }

    public function pickReturn(int $tripId): void
    {
        $this->resetErrorBag('retTripId');
        $trip = Trip::find($tripId);
        $error = $this->tripError($trip, $this->returnRoute(), $this->retDate)
            ?? $this->returnTimingError($trip, $this->outTripId ? Trip::find($this->outTripId) : null);
        if ($error) {
            $this->addError('retTripId', $error);

            return;
        }
        $this->retTripId = $trip->id;
    }

    /** ตรวจรอบฝั่งเซิร์ฟเวอร์: ต้องเป็นของเส้นทางและวันที่เลือก ยังเปิดขาย ยังไม่ออก และมีที่ว่าง */
    private function tripError(?Trip $trip, ?Route $route, ?string $date): ?string
    {
        if (! $trip || ! $route || $trip->route_id !== $route->id || $trip->departs_at->toDateString() !== $date) {
            return 'ไม่พบรอบนี้ในวันและเส้นทางที่เลือก กรุณาเลือกรอบใหม่';
        }
        if ($trip->departs_at->lte(now())) {
            return 'รอบนี้ออกเดินทางไปแล้ว กรุณาเลือกรอบอื่น';
        }
        if ($trip->status !== 'open' || $trip->seats_left <= 0) {
            return 'รอบนี้เต็มหรือปิดจองแล้ว กรุณาเลือกรอบอื่น';
        }

        return null;
    }

    /** ขากลับต้องออกหลังเรือขาไปถึงเกาะ (กฎเดียวกับ BookingService) */
    private function returnTimingError(?Trip $return, ?Trip $outbound): ?string
    {
        if ($return && $outbound && $return->departs_at->lt($outbound->arrives_at)) {
            return 'รอบกลับต้องออกหลังเรือขาไปถึงเกาะ กรุณาเลือกรอบที่ช้ากว่านี้';
        }

        return null;
    }

    // ---------- การนำทาง ----------

    public function next(): void
    {
        $this->resetErrorBag();

        $this->step = match (true) {
            $this->step === 1 && $this->validateBoat() => 2,
            $this->step === 2 && $this->validateOutbound() => $this->isRound() ? 3 : 4,
            $this->step === 3 && $this->validateReturn() => 4,
            default => $this->step,
        };
    }

    public function back(): void
    {
        $this->resetErrorBag();
        // เที่ยวเดียวไม่มีขั้นขากลับ: จากขั้นถัดไปย้อนกลับมาขั้นรอบขาไป
        $this->step = $this->step === 4 && ! $this->isRound() ? 2 : max(1, $this->step - 1);
    }

    private function validateOutbound(): bool
    {
        if ($this->validateDate('outDate', $this->outDate, today(), 'กรุณาเลือกวันเดินทาง', 'เลือกวันเดินทางตั้งแต่วันนี้เป็นต้นไป')) {
            $this->validateTrip('outTripId', $this->outTripId, 'กรุณาเลือกรอบเรือขาไป',
                fn (Trip $t) => $this->tripError($t, $this->outboundRoute(), $this->outDate));
        }

        return $this->getErrorBag()->isEmpty();
    }

    private function validateReturn(): bool
    {
        $min = $this->parseDate($this->outDate) ?? today();
        if ($this->validateDate('retDate', $this->retDate, $min, 'กรุณาเลือกวันกลับ', 'วันกลับต้องไม่ก่อนวันไป')) {
            $outbound = $this->outTripId ? Trip::find($this->outTripId) : null;
            $this->validateTrip('retTripId', $this->retTripId, 'กรุณาเลือกรอบเรือขากลับ',
                fn (Trip $t) => $this->tripError($t, $this->returnRoute(), $this->retDate) ?? $this->returnTimingError($t, $outbound));
        }

        return $this->getErrorBag()->isEmpty();
    }

    private function validateDate(string $field, ?string $value, Carbon $min, string $missing, string $tooEarly): bool
    {
        $date = $this->parseDate($value);
        $error = match (true) {
            ! $date => $missing,
            $date->lt($min) => $tooEarly,
            $date->gt($this->maxDate()) => 'จองล่วงหน้าได้ไม่เกิน '.$this->advanceDays().' วัน (ถึง '.thai_date($this->maxDate()).')',
            default => null,
        };
        if ($error) {
            $this->addError($field, $error);
        }

        return ! $error;
    }

    /** รอบที่เลือกไว้อาจเต็ม/ปิด/ออกไปแล้วระหว่างรอ ตรวจซ้ำตอนกดถัดไป แล้วล้างค่าถ้าใช้ไม่ได้ */
    private function validateTrip(string $field, ?int $tripId, string $missing, \Closure $check): void
    {
        if (! $tripId) {
            $this->addError($field, $missing);

            return;
        }
        $trip = Trip::find($tripId);
        if ($error = $trip ? $check($trip) : $missing) {
            $this->addError($field, $error);
            $this->{$field} = null;
        }
    }

    private function parseDate(?string $value): ?Carbon
    {
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = Carbon::createFromFormat('!Y-m-d', $value);

        return $date && $date->toDateString() === $value ? $date : null;
    }

    private function advanceDays(): int
    {
        return (int) config('ferry.booking_max_advance_days');
    }

    private function maxDate(): Carbon
    {
        return today()->addDays($this->advanceDays());
    }

    private function outboundRoute(): ?Route
    {
        return $this->opts()->outboundRoute($this->outPortId, $this->outIslandId);
    }

    private function returnRoute(): ?Route
    {
        return $this->opts()->returnRoute($this->retIslandId, $this->retPortId);
    }

    private function validateBoat(): bool
    {
        if (! $this->opts()->outboundRoute($this->outPortId, $this->outIslandId)) {
            $this->addError('outIslandId', 'ยังไม่มีเรือจากท่านี้ไปเกาะที่เลือก กรุณาเลือกเกาะอื่น');
        }
        if ($this->isRound() && ! $this->opts()->returnRoute($this->retIslandId, $this->retPortId)) {
            $this->addError('retPortId', 'ยังไม่มีเรือขากลับจากเกาะที่เลือกไปท่านี้ กรุณาเลือกท่าอื่น');
        }

        return $this->getErrorBag()->isEmpty();
    }

    private function opts(): WizardOptions
    {
        return app(WizardOptions::class);
    }

    private function isRound(): bool
    {
        return $this->tripType === 'round';
    }

    // ---------- แสดงผล ----------

    public function render()
    {
        $screens = self::SCREENS[$this->tripType];
        $screen = self::STEP_SCREEN[$this->step];

        $outRoute = $this->outboundRoute();
        $retRoute = $this->isRound() ? $this->returnRoute() : null;
        $outTrip = $this->outTripId ? Trip::find($this->outTripId) : null;
        $retTrip = $this->retTripId ? Trip::find($this->retTripId) : null;

        return view('livewire.reserve.wizard', [
            'position' => array_search($screen, $screens, true) + 1,
            'total' => count($screens),
            'tone' => self::TONES[$screen],
            'tones' => array_map(fn ($s) => self::TONES[$s], $screens),
            'title' => self::TITLES[$screen],
            'originPorts' => $this->opts()->originPorts(),
            'outIslands' => $this->opts()->islandsFrom($this->outPortId),
            'retIslands' => $this->opts()->returnIslands(),
            'retPorts' => $this->opts()->portsFromIsland($this->retIslandId),
            'outRoute' => $outRoute,
            'retRoute' => $retRoute,
            'outTrip' => $outTrip,
            'retTrip' => $retTrip,
            'outSlots' => $this->step === 2 ? $this->slots($outRoute, $this->outDate, $this->outTripId) : collect(),
            'retSlots' => $this->step === 3 ? $this->slots($retRoute, $this->retDate, $this->retTripId, $outTrip) : collect(),
            'today' => today()->toDateString(),
            'maxDate' => $this->maxDate()->toDateString(),
        ])->layout('components.layouts.mobile', ['title' => self::TITLES[$screen].' — เรือไปเกาะ']);
    }

    /**
     * ปุ่มรอบของวันนั้นจากฐานข้อมูลจริง: [trip, state, note]
     * state: full (ออกแล้ว/เต็ม/ไม่ทันเรือขาไป กดไม่ได้), selected, default
     * ยังไม่เช็กความจุตามจำนวนผู้โดยสาร (ยังไม่รู้จำนวนคนในขั้นนี้) เช็กแค่ที่นั่งเหลือ 0
     */
    private function slots(?Route $route, ?string $date, ?int $selectedId, ?Trip $after = null): Collection
    {
        if (! $route || ! $this->parseDate($date)) {
            return collect();
        }

        return $this->opts()->tripsOn($route, $date)->map(function (Trip $t) use ($selectedId, $after) {
            [$state, $note] = match (true) {
                $t->departs_at->lte(now()) => ['full', 'ออกแล้ว'],
                $t->seats_left <= 0 => ['full', 'เต็ม'],
                $after && $t->departs_at->lt($after->arrives_at) => ['full', 'ไม่ทันเรือขาไป'],
                $t->id === $selectedId => ['selected', 'ว่าง '.$t->seats_left.' ที่'],
                default => ['default', 'ว่าง '.$t->seats_left.' ที่'],
            };

            return ['trip' => $t, 'state' => $state, 'note' => $note];
        });
    }
}
