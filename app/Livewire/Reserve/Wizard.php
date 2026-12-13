<?php

namespace App\Livewire\Reserve;

use App\Exceptions\BookingException;
use App\Exceptions\PriceChangedException;
use App\Models\Booking;
use App\Models\Route;
use App\Models\Trip;
use App\Services\BookingService;
use App\Services\PriceCalculator;
use App\Services\WizardOptions;
use App\Support\PriceQuote;
use App\Support\ThaiPhone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Wizard จองเรือแบบใหม่ 4 ขั้น (ป้าย x/4 ทุกหน้า ทั้งไป-กลับและเที่ยวเดียว):
 * 1 รอบเรือขาไป+ขากลับในหน้าเดียว (เส้นทาง วัน ผู้โดยสาร มาจากหน้าแรก), 2 ข้อมูลผู้จอง (ฟอร์มเดียว),
 * 3 ตรวจสอบข้อมูล (นับเวลา 5 นาที), 4 ชำระเงิน (หน้า /booking/{token}/pay หลังกดชำระเงิน)
 * ค่าทั้งหมดอยู่ใน state ของคอมโพเนนต์ ย้อนกลับแล้วค่าไม่หาย ทุกขั้นตรวจฝั่งเซิร์ฟเวอร์ก่อนไปต่อ
 */
class Wizard extends Component
{
    /** เลขขั้นภายใน wizard (ขั้น 4 ชำระเงินอยู่นอกคอมโพเนนต์นี้) */
    private const STEP_TRIPS = 1;
    private const STEP_BOOKER = 2;
    private const STEP_SUMMARY = 3;

    /** หน้าจอของ flow ทั้งหมด (เลขขั้นที่แสดง = ตำแหน่งในรายการนี้) */
    private const SCREENS = ['trips', 'booker', 'summary', 'pay'];

    /** สีของป้ายขั้นผูกกับหน้าจอ */
    private const TONES = ['trips' => 'green', 'booker' => 'green', 'summary' => 'orange', 'pay' => 'purple'];

    private const STEP_SCREEN = [self::STEP_TRIPS => 'trips', self::STEP_BOOKER => 'booker', self::STEP_SUMMARY => 'summary'];

    private const TITLES = [
        'trips' => 'เลือกรอบเรือ', 'booker' => 'ข้อมูลผู้จอง', 'summary' => 'ตรวจสอบข้อมูลการจอง',
    ];

    #[Locked]
    public int $step = 1;
    public string $tripType = 'round';

    /** ทิศของขาแรก: to_island (ฝั่ง → เกาะ) | from_island (เกาะ → ฝั่ง) ขากลับกลับด้านเสมอ */
    public string $direction = 'to_island';

    // outPortId/retPortId = ท่าบนฝั่ง, outIslandId/retIslandId = เกาะ ของขานั้น ไม่ว่าทิศไหน
    public ?int $outPortId = null;
    public ?int $outIslandId = null;
    public ?int $retIslandId = null;
    public ?int $retPortId = null;
    /** true เมื่อผู้ใช้เลือกเกาะขากลับเอง (จากนั้นไม่ตามเกาะปลายทางขาไปแล้ว) */
    #[Locked]
    public bool $retIslandTouched = false;

    /** วันที่เก็บเป็น ISO (Y-m-d ค.ศ.) ตามเวลาไทย ส่วนหน้าจอแสดง dd/mm/yyyy */
    public ?string $outDate = null;
    public ?string $retDate = null;
    /** true เมื่อผู้ใช้เลือกวันกลับเอง (จากนั้นวันกลับไม่ตามวันไปแล้ว ยกเว้นเมื่อก่อนวันไป) */
    #[Locked]
    public bool $retDateTouched = false;

    #[Locked]
    public ?int $outTripId = null;
    #[Locked]
    public ?int $retTripId = null;

    /** ข้อความแจ้งเมื่อถูกพากลับมาเลือกรอบใหม่ (เช่น ที่นั่งไม่พอจำนวนผู้โดยสาร) */
    #[Locked]
    public ?string $notice = null;

    // ---------- ขั้น 2: ข้อมูลผู้จอง ----------

    public string $contactName = '';
    /** เบอร์โทรเก็บแบบ normalize (ตัวเลขล้วน) หลังผ่านการตรวจ */
    public string $contactPhone = '';
    public string $emergencyPhone = '';
    public string $contactEmail = '';
    /** car | plane | tour_bus */
    public ?string $arrivalBy = null;

    // ผู้โดยสาร: มาจาก query ของหน้าแรกเท่านั้น (prefill) ล็อกไว้ ผู้ใช้แก้ผ่านคำขอ Livewire ไม่ได้
    #[Locked]
    public int $totalPax = 1;
    #[Locked]
    public int $adults = 1;
    #[Locked]
    public int $children = 0;
    /** อายุเด็กรายคน (ปี) ยาวเท่า $children */
    #[Locked]
    public array $childAges = [];
    /** index เด็กเล็กที่ลูกค้าติ๊กซื้อที่นั่ง (จาก buy ใน URL) */
    #[Locked]
    public array $childBuy = [];

    /** no | yes (ตั้งต้นเป็น "ไม่มี") */
    public ?string $pet = 'no';

    public string $dropoffPlace = '';
    public string $pickupPlace = '';

    // ---------- ขั้น 3: หน้าสรุป ----------

    /** เวลาที่เข้าหน้าสรุป (unix timestamp) ตั้งฝั่งเซิร์ฟเวอร์เท่านั้น ใช้ตัดสินว่าหมดเวลากดชำระเงินหรือยัง */
    #[Locked]
    public ?int $summaryStartedAt = null;

    /** ยอดรวมที่แสดงให้ผู้ใช้เห็นตอนเข้าหน้าสรุป ถ้าคำนวณใหม่ตอนชำระเงินแล้วไม่ตรง ต้องหยุดและแจ้งก่อน */
    #[Locked]
    public ?int $shownTotal = null;

    /** hash ของข้อมูลการจองที่ผ่านการตรวจตอนเข้าหน้าสรุป (ช่อง wire:model ล็อกไม่ได้ จึงเทียบตอนชำระเงิน) */
    #[Locked]
    public ?string $confirmedHash = null;

    /** ข้อความแจ้งบนหน้าสรุป (ราคาเปลี่ยน, ข้อมูลเปลี่ยน, หมดเวลา, จองไม่สำเร็จ) */
    #[Locked]
    public ?string $summaryNotice = null;

    /** สีของกล่องข้อความแจ้งบนหน้าสรุป: warning (หมดเวลา ราคาหรือข้อมูลเปลี่ยน) | danger (จองไม่สำเร็จ) */
    #[Locked]
    public string $summaryNoticeVariant = 'danger';

    /** true เมื่อมาจากลิงก์ "แก้ไข" บนหน้าสรุป หรือถูกส่งกลับไปแก้ตอนกดชำระเงิน/ต่อเวลา (แสดงปุ่ม "กลับไปหน้าสรุป") ล้างเมื่อเข้าหน้าสรุปอีกครั้ง */
    #[Locked]
    public bool $editing = false;

    /** เหตุที่รอบขากลับถูกล้างเพราะขาไปที่แก้ใหม่ (แสดงในหน้าเลือกขากลับแทน "กรุณาเลือกรอบเรือขากลับ") */
    #[Locked]
    public ?string $retResetReason = null;

    /** รอบขากลับที่ถูกล้างเพราะชนกับขาไปใหม่ ใช้ตัดสินว่าเหตุผลข้างบนยังจริงอยู่ไหมเมื่อเปลี่ยนขาไปอีก */
    #[Locked]
    public ?int $retClashTripId = null;

    public function mount(): void
    {
        $this->outPortId = $this->opts()->originPorts()->first()?->id;
        $this->syncOutIsland();
        $this->outDate = today()->toDateString();
        $this->retDate = $this->outDate;
        $this->prefill(request()->query());
    }

    /**
     * ค่าตั้งต้นจาก URL (ฟอร์มค้นหาหน้าแรก): origin, dest (id ท่า), type, date, ret (Y-m-d), pax
     * ใช้ตอนเปิดหน้าครั้งเดียว ค่าที่ไม่ส่งหรือใช้ไม่ได้ถูกเมิน (คงค่าตั้งต้นเดิม) การตรวจแต่ละขั้นยังทำตามปกติ
     */
    private function prefill(array $query): void
    {
        $text = fn (string $key) => is_string($query[$key] ?? null) ? $query[$key] : '';
        $number = fn (string $key) => ctype_digit($text($key)) ? (int) $text($key) : 0;
        $dateFrom = function (string $key, Carbon $min) use ($text): ?string {
            $date = $this->parseDate($text($key));

            return $date && $date->betweenIncluded($min, $this->maxDate()) ? $date->toDateString() : null;
        };

        if (in_array($text('type'), ['oneway', 'round'], true)) {
            $this->tripType = $text('type');
        }
        if ($route = $this->opts()->offeredOutbound($number('origin'), $number('dest'))) {
            $this->outPortId = $route->origin_port_id;
            $this->outIslandId = $route->destination->island_id;
            $this->syncReturnFromOutbound();
        } elseif ($route = $this->opts()->offeredFromIsland($number('origin'), $number('dest'))) {
            $this->direction = 'from_island';
            $this->outPortId = $route->destination_port_id;
            $this->outIslandId = $route->origin->island_id;
            $this->syncReturnFromOutbound();
        }
        if ($date = $dateFrom('date', today())) {
            $this->outDate = $this->retDate = $date;
        }
        if ($date = $dateFrom('ret', $this->parseDate($this->outDate))) {
            $this->retDate = $date;
            $this->retDateTouched = true;
        }
        $pax = $number('pax');
        if ($pax >= 1 && $pax <= $this->maxPax()) {
            $this->adults = $this->totalPax = $pax;
        }
        // ผู้ใหญ่/เด็ก/อายุเด็กจากหน้าแรก (ชุดที่ไม่ครบหรือไม่ตรงกันถูกเมิน) การตรวจอายุยังทำตามปกติในหน้าผู้โดยสาร
        $adults = $number('adults');
        $children = $number('children');
        $ages = array_map('trim', explode(',', $text('ages')));
        if ($adults >= 1 && $adults + $children <= $this->maxPax()
            && ($children === 0 || (count($ages) === $children && collect($ages)->every(fn ($a) => ctype_digit($a) && strlen($a) <= 2)))) {
            $this->adults = $adults;
            $this->children = $children;
            $this->childAges = $children > 0 ? array_map('intval', $ages) : [];
            $this->totalPax = $adults + $children;
            $this->childBuy = \App\Support\ReserveSearch::buyFromQuery($query, $this->childAges);
        }
    }

    // ---------- เส้นทาง: ตัวเลือกต้องตรงกับเส้นทางจริง (ค่าตั้งต้นมาจากหน้าแรก ไม่มีหน้าเลือกใน wizard แล้ว) ----------

    /** เส้นทางก่อนผู้ใช้เปลี่ยนตัวเลือกขั้น 1 (ใช้ภายในคำขอเดียว ไม่เก็บใน state) */
    protected ?array $routesBefore = null;

    public function updating(string $name): void
    {
        if (in_array($name, ['direction', 'outPortId','outIslandId', 'retIslandId', 'retPortId'], true)) {
            $this->routesBefore = [$this->outboundRoute()?->id, $this->returnRoute()?->id];
        }
    }

    /** ผู้ใช้แก้ค่าช่องใดแล้ว ข้อความ error ของช่องนั้น (เช่น childAges.1) หายทันที ช่องอื่นคงไว้ */
    public function updated(string $name): void
    {
        $this->resetErrorBag($name);
    }

    public function updatedOutPortId(): void
    {
        $this->syncOutIsland();
        $this->clearTripsOfChangedRoutes();
    }

    public function updatedOutIslandId(): void
    {
        // ออกจากเกาะ: เกาะเป็นต้นทาง ท่าปลายทางต้องตามเกาะ
        $this->fromIsland() ? $this->syncOutIsland() : $this->syncReturnFromOutbound();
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
        // ออกจากเกาะ: ท่าบนฝั่งเป็นต้นทางขากลับ เกาะปลายทางต้องตามท่า
        if ($this->fromIsland()) {
            $this->retIslandTouched = true;
            $this->syncRetPort();
        }
        $this->clearTripsOfChangedRoutes();
    }

    public function updatedDirection(): void
    {
        $this->direction = $this->direction === 'from_island' ? 'from_island' : 'to_island';
        $this->retIslandTouched = false;
        $this->syncOutIsland();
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
            $this->clearRetResetReason();
        }
    }

    private function clearRetResetReason(): void
    {
        $this->retResetReason = null;
        $this->retClashTripId = null;
    }

    public function updatedTripType(): void
    {
        $this->tripType = $this->tripType === 'oneway' ? 'oneway' : 'round';
    }

    private function syncOutIsland(): void
    {
        if ($this->fromIsland()) {
            $islands = $this->opts()->returnIslands();
            if (! $islands->contains('id', $this->outIslandId)) {
                $this->outIslandId = $islands->first()?->id;
            }
            $ports = $this->opts()->portsFromIsland($this->outIslandId);
            if (! $ports->contains('id', $this->outPortId)) {
                $this->outPortId = $ports->first()?->id;
            }
        } else {
            $islands = $this->opts()->islandsFrom($this->outPortId);
            if (! $islands->contains('id', $this->outIslandId)) {
                $this->outIslandId = $islands->first()?->id;
            }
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
        if ($this->fromIsland()) {
            $ports = $this->opts()->originPorts();
            if (! $ports->contains('id', $this->retPortId)) {
                $this->retPortId = $ports->contains('id', $this->outPortId) ? $this->outPortId : $ports->first()?->id;
            }
            $islands = $this->opts()->islandsFrom($this->retPortId);
            if (! $islands->contains('id', $this->retIslandId)) {
                $this->retIslandId = $islands->contains('id', $this->outIslandId) ? $this->outIslandId : $islands->first()?->id;
            }

            return;
        }
        $ports = $this->opts()->portsFromIsland($this->retIslandId);
        if ($ports->contains('id', $this->retPortId)) {
            return;
        }
        $this->retPortId = $ports->contains('id', $this->outPortId) ? $this->outPortId : $ports->first()?->id;
    }

    // ---------- ขั้น 1: วันที่และรอบเรือ ----------

    public function updatedOutDate(): void
    {
        $this->outTripId = null;
        $out = $this->parseDate($this->outDate);
        $ret = $this->parseDate($this->retDate);
        // วันกลับตามวันไปจนกว่าผู้ใช้เลือกเอง และต้องไม่ก่อนวันไปเสมอ
        if ($out && (! $this->retDateTouched || ! $ret || $ret->lt($out)) && $this->retDate !== $this->outDate) {
            if ($this->retTripId && $this->isRound()) {
                $this->retClashTripId = null;
                $this->retResetReason = $ret && $ret->lt($out)
                    ? 'วันกลับเดิมอยู่ก่อนวันไปที่แก้ใหม่ จึงเลื่อนวันกลับเป็น '.date_numeric($out).' กรุณาเลือกรอบขากลับใหม่'
                    : 'วันกลับเปลี่ยนตามวันไปที่แก้ใหม่เป็น '.date_numeric($out).' กรุณาเลือกรอบขากลับใหม่';
            }
            $this->retDate = $this->outDate;
            $this->retTripId = null;
        }
    }

    public function updatedRetDate(): void
    {
        $this->retDateTouched = true;
        $this->retTripId = null;
        $this->clearRetResetReason();
    }

    public function pickOutbound(int $tripId): void
    {
        $this->resetErrorBag('outTripId');
        $trip = Trip::find($tripId);
        if ($error = $this->tripError($trip, $this->outboundRoute(), $this->outDate)) {
            if (! $this->repickedOwnTrip($tripId, $this->outTripId)) {
                $this->addError('outTripId', $error);
            }

            return;
        }
        $this->outTripId = $trip->id;
        $this->notice = null;
        // รอบกลับที่เลือกไว้แล้วไม่ทันรอบขาไปใหม่ ต้องเลือกใหม่
        $ret = $this->retTripId ? Trip::find($this->retTripId) : null;
        if ($ret && $this->returnTimingError($ret, $trip)) {
            $this->retTripId = null;
            $this->retClashTripId = $ret->id;
            $this->retResetReason = 'รอบขากลับเดิม ('.$ret->departs_at->format('H:i').' น.) ออกก่อนเรือขาไปรอบใหม่ถึง'.$this->arrivalPlace().' กรุณาเลือกรอบขากลับใหม่';
        } elseif ($this->retClashTripId && ! $this->returnTimingError(Trip::find($this->retClashTripId), $trip)) {
            // ขาไปรอบนี้ทันรอบขากลับเดิมแล้ว เหตุผลที่ค้างไว้ไม่จริงอีกต่อไป
            $this->clearRetResetReason();
        }
    }

    public function pickReturn(int $tripId): void
    {
        $this->resetErrorBag('retTripId');
        $trip = Trip::find($tripId);
        $error = $this->tripError($trip, $this->returnRoute(), $this->retDate)
            ?? $this->returnTimingError($trip, $this->outTripId ? Trip::find($this->outTripId) : null);
        if ($error) {
            if (! $this->repickedOwnTrip($tripId, $this->retTripId)) {
                $this->addError('retTripId', $error);
            }

            return;
        }
        $this->retTripId = $trip->id;
        $this->clearRetResetReason();
        $this->notice = null;
    }

    /** กดรอบเดิมที่ยืนยันไว้ซ้ำแล้วใช้ไม่ได้ (เช่น หน้าค้างอยู่ หลังจองจากอีกแท็บ): พาไปการจองของตัวเองถ้ามี */
    private function repickedOwnTrip(int $tripId, ?int $selectedId): bool
    {
        return $tripId === $selectedId && $this->goToOwnBooking($this->unchangedConfirmation());
    }

    /** ตรวจรอบฝั่งเซิร์ฟเวอร์: ต้องเป็นของเส้นทางและวันที่เลือก ยังเปิดขาย ยังไม่ออก และมีที่ว่าง ($leg ใช้ในข้อความที่นั่งไม่พอ) */
    private function tripError(?Trip $trip, ?Route $route, ?string $date, string $leg = ''): ?string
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
        if ($trip->seats_left < $this->seatsNeeded()) {
            return $this->seatsShortMessage($trip, $leg);
        }

        return null;
    }

    private function seatsShortMessage(Trip $trip, string $leg = ''): string
    {
        $time = $trip->departs_at->format('H:i');
        $seats = $this->seatsNeeded();
        // มีเด็กเล็กนั่งตัก (ที่นั่ง < คน): บอกเป็นจำนวนที่นั่ง ไม่ใช่จำนวนคน (ถ้อยคำหน้าเว็บปรับใน C3)
        $need = $seats === $this->totalPax ? "มีผู้โดยสาร {$this->totalPax} คน" : "ต้องใช้ {$seats} ที่นั่ง";

        return "ที่นั่งไม่พอ: รอบ{$leg} {$time} น. เหลือ {$trip->seats_left} ที่ แต่{$need} กรุณาเลือกรอบอื่น";
    }

    /**
     * การจัดผู้โดยสารตามกฎเด็กเล็ก (สูตรเดียวกับ BookingService): ใช้นับที่นั่ง คิดราคา และ fingerprint
     * อายุที่ยังไม่ผ่านการตรวจถูกอ่านเป็นตัวเลข (ค่า prefill เป็นตัวเลขเสมอ) buy ที่ใช้ไม่ได้แล้วถูกตัดทิ้ง
     */
    private function passengerPlan(): \App\Support\PassengerPlan
    {
        $ages = array_map('intval', $this->childAges);
        $calc = app(PriceCalculator::class);

        return $calc->plan($this->adults, $ages, $calc->validBuy($ages, $this->childBuy));
    }

    /** ที่นั่งที่ต้องใช้ต่อขา (เด็กเล็กนั่งตักไม่ใช้ที่นั่ง) */
    private function seatsNeeded(): int
    {
        return $this->passengerPlan()->seats();
    }

    /** ขากลับต้องออกหลังเรือขาไปถึงเกาะ (กฎเดียวกับ BookingService) */
    private function returnTimingError(?Trip $return, ?Trip $outbound): ?string
    {
        if ($return && $outbound && $return->departs_at->lt($outbound->arrives_at)) {
            return 'รอบกลับต้องออกหลังเรือขาไปถึง'.$this->arrivalPlace().' กรุณาเลือกรอบที่ช้ากว่านี้';
        }

        return null;
    }

    // ---------- การนำทาง ----------

    public function next(): void
    {
        $this->resetErrorBag();
        $this->notice = null;

        $confirmed = $this->unchangedConfirmation();
        if ($this->step === self::STEP_BOOKER) {
            $this->nextBooker($confirmed);

            return;
        }
        if ($this->step !== self::STEP_TRIPS) {
            return;
        }

        // ตรวจทุกขา (ไป-กลับ ตรวจขากลับด้วยแม้ขาไปไม่ผ่าน) แจ้ง error ของทุกขาที่ขาดพร้อมกัน
        // ไม่ผ่าน: อยู่หน้าเดิมแล้วเลื่อนไปหา error แรกในหน้า (ขาไปก่อน)
        $this->validateOutbound();
        if ($this->isRound()) {
            $this->validateReturn();
        }
        if ($this->getErrorBag()->isEmpty()) {
            $this->step = self::STEP_BOOKER;
        } else {
            $this->goToOwnBooking($confirmed) || $this->dispatch('scroll-to-error');
        }
    }

    public function back(): void
    {
        $this->resetErrorBag();
        $this->notice = null;

        // หน้าสรุปย้อนกลับไปฟอร์มผู้จอง (กลับมาหน้าสรุปอีกครั้งจะเริ่มนับเวลาใหม่)
        $this->step = $this->step === self::STEP_SUMMARY ? self::STEP_BOOKER : self::STEP_TRIPS;
    }

    // ---------- ขั้น 2: ข้อมูลผู้จอง (ฟอร์มเดียว) ----------

    private function nextBooker(?string $confirmed): void
    {
        // ตรวจครั้งเดียวทุกช่อง (error ครบ) ไม่ผ่านอยู่หน้าเดิมแล้วเลื่อนไปช่องแรกที่ผิด
        if (! $this->validateBooker()) {
            if (! $this->goToOwnBooking($confirmed)) {
                $this->dispatch('scroll-to-error');
            }

            return;
        }
        if ($this->revalidate()) {
            // ข้อมูลอาจถูกแก้ระหว่างกลับไปแก้ไข: ตรวจทุกขั้นก่อนเข้าหน้าสรุป ไม่ผ่านจะถูกพาไปหน้าที่ต้องแก้
            $this->enterSummary();
        } else {
            $this->goToOwnBooking($confirmed) || $this->dispatch('scroll-to-error');
        }
    }

    /** เรียก validate เดิมของทุกหมวดในฟอร์มต่อกัน ไม่หยุดที่หมวดแรกที่ไม่ผ่าน (คืน true เมื่อไม่มี error เลย) ผู้โดยสารตรวจใน revalidate() */
    private function validateBooker(): bool
    {
        $this->validateContact();
        $this->validateEmailAndArrival();
        $this->validatePet();
        $this->validatePlaces();

        return $this->getErrorBag()->isEmpty();
    }

    /** ลิงก์ "แก้ไข" ต่อหมวดบนหน้าสรุป: พาไปหน้าของหมวดนั้น ข้อมูลอื่นคงไว้ */
    public function edit(string $section): void
    {
        $target = match ($section) {
            'trips' => self::STEP_TRIPS,
            'booker', 'stay' => self::STEP_BOOKER,
            default => null,
        };
        if ($this->step !== self::STEP_SUMMARY || ! $target) {
            return;
        }
        $this->resetErrorBag();
        $this->notice = $this->summaryNotice = null;
        $this->clearRetResetReason();
        $this->editing = true;
        $this->step = $target;
    }

    /**
     * ปุ่ม "กลับไปหน้าสรุป" (หลังกด "แก้ไข" บนหน้าสรุป หรือถูกส่งกลับตอนกดชำระเงิน/ต่อเวลา): ตรวจทุกขั้นซ้ำฝั่งเซิร์ฟเวอร์
     * ไม่ผ่าน → พาไปหน้าที่ต้องแก้พร้อม error (ยังอยู่ในโหมดแก้ไข ปุ่มยังอยู่)
     * ผ่าน → เข้าหน้าสรุป เริ่มนับเวลาใหม่ คำนวณยอดและ hash ใหม่
     */
    public function backToSummary(): void
    {
        if (! $this->editing || $this->step === self::STEP_SUMMARY) {
            return;
        }
        $this->resetErrorBag();
        $this->notice = $this->summaryNotice = null;
        $confirmed = $this->unchangedConfirmation();
        if ($this->revalidate()) {
            $this->enterSummary();
        } else {
            $this->goToOwnBooking($confirmed);
        }
    }

    /** 1/6 ชื่อผู้จอง เบอร์โทรหลัก เบอร์ฉุกเฉิน */
    private function validateContact(): bool
    {
        $this->contactName = trim(preg_replace('/\s+/u', ' ', $this->contactName));
        if ($this->contactName === '') {
            $this->addError('contactName', 'กรุณากรอกชื่อผู้จอง');
        } elseif (mb_strlen($this->contactName) > 120) {
            $this->addError('contactName', 'ชื่อยาวเกินไป (ไม่เกิน 120 ตัวอักษร)');
        }

        $main = $this->checkPhone('contactPhone', 'กรุณากรอกเบอร์โทรหลัก');
        $emergency = $this->checkPhone('emergencyPhone', 'กรุณากรอกเบอร์ฉุกเฉิน');
        if ($main && $emergency && $main === $emergency) {
            $this->addError('emergencyPhone', 'เบอร์ฉุกเฉินต้องเป็นคนละเบอร์กับเบอร์โทรหลัก (ใช้เบอร์ของคนที่ติดต่อได้ถ้าโทรหาท่านไม่ติด)');
        }
        if ($this->getErrorBag()->isEmpty()) {
            $this->contactPhone = $main;
            $this->emergencyPhone = $emergency;

            return true;
        }

        return false;
    }

    /** คืนเบอร์แบบ normalize ถ้าถูกต้อง ไม่งั้นบันทึกข้อผิดพลาดแล้วคืน null */
    private function checkPhone(string $field, string $missing): ?string
    {
        $value = trim($this->{$field});
        if ($value === '') {
            $this->addError($field, $missing);

            return null;
        }
        if (! ThaiPhone::isValid($value)) {
            $this->addError($field, 'เบอร์โทรไม่ถูกต้อง กรอกเบอร์มือถือ 10 หลัก เช่น 081-234-5678 หรือเบอร์บ้าน เช่น 02-123-4567');

            return null;
        }

        return ThaiPhone::normalize($value);
    }

    /** 2/6 อีเมล (ส่งการยืนยันไปที่นี่) และมาโดย */
    private function validateEmailAndArrival(): bool
    {
        $this->contactEmail = mb_strtolower(trim($this->contactEmail));
        if ($this->contactEmail === '') {
            $this->addError('contactEmail', 'กรุณากรอกอีเมล');
        } elseif (mb_strlen($this->contactEmail) > 190 || ! filter_var($this->contactEmail, FILTER_VALIDATE_EMAIL)) {
            $this->addError('contactEmail', 'รูปแบบอีเมลไม่ถูกต้อง ตัวอย่างที่ถูกต้อง: name@example.com');
        }
        if (! array_key_exists((string) $this->arrivalBy, Booking::ARRIVAL_LABELS)) {
            $this->addError('arrivalBy', 'กรุณาเลือกว่าเดินทางมาท่าเรือโดยอะไร');
        }

        return $this->getErrorBag()->isEmpty();
    }

    /** 3/6 จำนวนผู้โดยสาร และอายุเด็กรายคน */
    private function validatePassengers(): bool
    {
        $this->syncPassengers();
        // ช่องอายุกว้างครึ่งจอและป้ายบอก "เด็กคนที่ n" อยู่แล้ว ข้อความจึงสั้น และเว้นวรรคไม่ตัดบรรทัดระหว่างเลขกับหน่วย
        // ยกเว้นอายุเกิน: บอกสิ่งที่ต้องทำ เป็นสองวลีคั่นด้วยช่องว่างปกติ (ช่องนั้นขยายเต็มแถว ตัดบรรทัดได้ระหว่างวลีเท่านั้น)
        $max = $this->childMaxAge();
        foreach ($this->childAges as $i => $age) {
            $field = "childAges.$i";
            $age = is_string($age) ? trim($age) : $age;
            if ($age === null || $age === '') {
                $this->addError($field, 'กรุณากรอกอายุ');
            } elseif (! (is_int($age) && $age >= 0) && ! (is_string($age) && ctype_digit($age))) {
                $this->addError($field, "ใส่ตัวเลข 0–{$max}\u{00A0}ปี");
            } elseif ((int) $age > $max) {
                $this->addError($field, "อายุ\u{00A0}".($max + 1)."\u{00A0}ปีขึ้นไปนับเป็นผู้ใหญ่ กรุณาลดจำนวนเด็กและเพิ่มผู้ใหญ่");
            } else {
                $this->childAges[$i] = (int) $age;
            }
        }

        return $this->getErrorBag()->isEmpty();
    }

    /**
     * ทุกขา (ไป และกลับถ้ามี) ต้องยังจองได้และมีที่นั่งเหลือ >= ที่นั่งที่ต้องใช้ (seatsNeeded: เด็กเล็กนั่งตักไม่นับ)
     * ถ้าไม่พอ ล้างรอบของขานั้นแล้วพากลับไปเลือกรอบใหม่ (ขาไปก่อน ถ้าไม่พอทั้งสองขา)
     */
    private function checkSeats(): bool
    {
        $out = $this->outTripId ? Trip::find($this->outTripId) : null;
        if ($error = $out ? $this->tripError($out, $this->outboundRoute(), $this->outDate) : 'กรุณาเลือกรอบเรือขาไป') {
            $this->outTripId = null;
            $this->notice = $this->legNotice($error, $out, 'ขาไป');
            $this->step = self::STEP_TRIPS;

            return false;
        }
        if ($this->isRound()) {
            $ret = $this->retTripId ? Trip::find($this->retTripId) : null;
            $error = $ret ? ($this->tripError($ret, $this->returnRoute(), $this->retDate) ?? $this->returnTimingError($ret, $out)) : 'กรุณาเลือกรอบเรือขากลับ';
            if ($error) {
                $this->retTripId = null;
                $this->notice = $this->legNotice($error, $ret, 'ขากลับ');
                $this->step = self::STEP_TRIPS;

                return false;
            }
        }

        return true;
    }

    private function legNotice(string $error, ?Trip $trip, string $leg): string
    {
        return $trip && $trip->seats_left < $this->seatsNeeded() && $trip->seats_left > 0
            ? $this->seatsShortMessage($trip, $leg)
            : "รอบเรือ{$leg}ที่เลือกไว้ใช้ไม่ได้แล้ว: {$error}";
    }

    /** 4/6 สัตว์เลี้ยง (มีหรือไม่มี) */
    private function validatePet(): bool
    {
        if (! in_array($this->pet, ['no', 'yes'], true)) {
            $this->addError('pet', 'กรุณาเลือกว่ามีสัตว์เลี้ยงหรือไม่');
        }

        return $this->getErrorBag()->isEmpty();
    }

    /** 5/6 ที่พักให้รถไปส่ง/ไปรับกลับ (ไม่บังคับ) */
    private function validatePlaces(): bool
    {
        foreach (['dropoffPlace', 'pickupPlace'] as $field) {
            $this->{$field} = trim(preg_replace('/\s+/u', ' ', $this->{$field}));
            if (mb_strlen($this->{$field}) > 190) {
                $this->addError($field, 'ชื่อที่พักยาวเกินไป (ไม่เกิน 190 ตัวอักษร)');
            }
        }

        return $this->getErrorBag()->isEmpty();
    }

    // ---------- ผู้โดยสาร (อ่านอย่างเดียวในหน้านี้ แก้ที่หน้าแรก) ----------

    /** ให้ค่าทั้งสามสอดคล้องกันเสมอ และปรับช่องอายุเด็กให้ยาวเท่าจำนวนเด็ก (คงค่าที่กรอกไว้) */
    private function syncPassengers(): void
    {
        $this->adults = $this->clamp($this->adults, 1, $this->maxPax());
        $this->children = $this->clamp($this->children, 0, $this->maxPax() - $this->adults);
        $this->totalPax = $this->adults + $this->children;

        $ages = array_values(array_slice($this->childAges, 0, $this->children));
        $this->childAges = array_pad($ages, $this->children, null);
    }

    private function clamp(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }

    /** อายุเด็กสูงสุด (ปี) จาก config อายุมากกว่านี้นับเป็นผู้ใหญ่ */
    private function childMaxAge(): int
    {
        return (int) config('ferry.child_max_age');
    }

    private function maxPax(): int
    {
        return max(1, (int) config('ferry.max_passengers'));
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
            $this->validateTrip('retTripId', $this->retTripId, $this->retResetReason ?? 'กรุณาเลือกรอบเรือขากลับ',
                fn (Trip $t) => $this->tripError($t, $this->returnRoute(), $this->retDate, 'ขากลับ') ?? $this->returnTimingError($t, $outbound));
        }

        return $this->getErrorBag()->isEmpty();
    }

    private function validateDate(string $field, ?string $value, Carbon $min, string $missing, string $tooEarly): bool
    {
        $date = $this->parseDate($value);
        $error = match (true) {
            ! $date => $missing,
            $date->lt($min) => $tooEarly,
            $date->gt($this->maxDate()) => 'จองล่วงหน้าได้ไม่เกิน '.$this->advanceDays().' วัน (ถึง '.date_numeric($this->maxDate()).')',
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
        return \App\Support\ReserveSearch::lastBookableDate();
    }

    private function outboundRoute(): ?Route
    {
        return $this->fromIsland()
            ? $this->opts()->returnRoute($this->outIslandId, $this->outPortId)
            : $this->opts()->outboundRoute($this->outPortId, $this->outIslandId);
    }

    private function returnRoute(): ?Route
    {
        return $this->fromIsland()
            ? $this->opts()->outboundRoute($this->retPortId, $this->retIslandId)
            : $this->opts()->returnRoute($this->retIslandId, $this->retPortId);
    }

    private function fromIsland(): bool
    {
        return $this->direction === 'from_island';
    }

    /** คำเรียกปลายทางของขาแรกในข้อความถึงลูกค้า */
    private function arrivalPlace(): string
    {
        return $this->fromIsland() ? 'ฝั่ง' : 'เกาะ';
    }

    private function validateBoat(): bool
    {
        $from = $this->fromIsland();
        if (! $this->outboundRoute()) {
            $this->addError('outIslandId', $from ? 'ยังไม่มีเรือจากเกาะนี้ไปท่าที่เลือก กรุณาเลือกเกาะอื่น' : 'ยังไม่มีเรือจากท่านี้ไปเกาะที่เลือก กรุณาเลือกเกาะอื่น');
        }
        if ($this->isRound() && ! $this->returnRoute()) {
            $from
                ? $this->addError('retIslandId', 'ยังไม่มีเรือขากลับจากท่านี้ไปเกาะที่เลือก กรุณาเลือกเกาะอื่น')
                : $this->addError('retPortId', 'ยังไม่มีเรือขากลับจากเกาะที่เลือกไปท่านี้ กรุณาเลือกท่าอื่น');
        }

        return $this->getErrorBag()->isEmpty();
    }

    /** ลิงก์ "แก้ไข" กลับหน้าแรกพร้อมค่าค้นหาเดิมครบ (รูปแบบเดียวกับที่หน้าแรกส่งมา /reserve) */
    private function searchUrl(?Route $route): string
    {
        if (! $route) {
            return route('home');
        }
        $ages = array_map(fn ($a) => is_numeric($a) ? (int) $a : null, $this->childAges);
        $withChildren = $this->children > 0 && count($ages) === $this->children && ! in_array(null, $ages, true);

        return route('home', array_filter([
            'origin' => $route->origin_port_id,
            'dest' => $route->destination_port_id,
            'type' => $this->tripType,
            'date' => $this->outDate,
            'ret' => $this->isRound() ? $this->retDate : null,
            'adults' => $this->adults,
            'children' => $withChildren ? $this->children : null,
            'ages' => $withChildren ? implode(',', $ages) : null,
            'buy' => $withChildren && $this->childBuy !== [] ? implode(',', $this->childBuy) : null,
        ], fn ($v) => $v !== null));
    }

    private function opts(): WizardOptions
    {
        return app(WizardOptions::class);
    }

    private function isRound(): bool
    {
        return $this->tripType === 'round';
    }

    // ---------- ขั้น 3: ตัวนับเวลาให้กดชำระเงิน (ที่นั่งยังไม่ถูกกันจนกว่าจะกดชำระเงิน) ----------

    /** เข้าหน้าสรุป (หลังตรวจข้อมูลครบแล้ว) เริ่มนับเวลาใหม่ และจำยอดรวมกับข้อมูลที่ผู้ใช้กำลังจะยืนยัน */
    private function enterSummary(): void
    {
        $this->step = self::STEP_SUMMARY;
        $this->editing = false;
        $this->clearRetResetReason();
        $this->summaryStartedAt = now()->getTimestamp();
        $this->shownTotal = $this->currentQuote()->total;
        $this->confirmedHash = $this->fingerprint();
    }

    /**
     * กดชำระเงิน: ไม่เชื่อ state ฝั่งเบราว์เซอร์ ตรวจทุกขั้นซ้ำ เทียบกับข้อมูลที่ยืนยันไว้ คำนวณราคาใหม่
     * แล้วจึงสร้างการจองจริง (กันที่นั่ง + ออกเลข BK) และพาไปหน้าสถานะการจอง
     */
    public function pay()
    {
        $this->resetErrorBag();
        $this->notice = $this->summaryNotice = null;
        if ($this->step !== self::STEP_SUMMARY) {
            return null;
        }
        // หาการจองเดิมก่อนตรวจเวลาและที่นั่ง
        $confirmed = $this->unchangedConfirmation();
        if ($this->goToOwnBooking($confirmed)) {
            return null;
        }
        if ($this->secondsLeft() <= 0) {
            $this->summaryNoticeVariant = 'warning';
            $this->summaryNotice = 'หมดเวลากดชำระเงินแล้ว กรุณากด "ต่อเวลา" เพื่อตรวจที่นั่งและราคาอีกครั้ง';

            return null;
        }
        if (! $this->revalidate()) {
            // คำขอคู่ขนานอาจสร้างการจองเสร็จระหว่างที่คำขอนี้กำลังตรวจที่นั่ง
            if (! $this->goToOwnBooking($confirmed)) {
                $this->offerWayBackToSummary();
            }

            return null;
        }
        if (! hash_equals((string) $this->confirmedHash, $this->fingerprint())) {
            $this->enterSummary();
            $this->summaryNoticeVariant = 'warning';
            $this->summaryNotice = 'ข้อมูลการจองมีการเปลี่ยนแปลงหลังตรวจสอบ กรุณาตรวจสอบข้อมูลด้านล่างอีกครั้ง แล้วกดชำระเงิน';

            return null;
        }
        if ($this->priceChanged()) {
            return null;
        }

        try {
            // ที่นั่งตัดสินจริงในธุรกรรมของ BookingService (ล็อกแถวรอบเรือ) การตรวจข้างบนเป็นแค่ด่านแรก
            $booking = app(BookingService::class)->create($this->bookingData() + ['expected_total' => $this->shownTotal]);
        } catch (PriceChangedException) {
            // ราคาถูกแก้ระหว่างการเทียบข้างบนกับธุรกรรมจอง
            $this->askToConfirmNewPrice();

            return null;
        } catch (BookingException $e) {
            $this->bookingRejected($e);

            return null;
        }

        return $this->showBooking($booking);
    }

    private function showBooking(Booking $booking)
    {
        // เปิดชำระออนไลน์ (มีคีย์ Omise) → หน้าเลือกวิธีจ่าย ไม่เปิด → หน้าสถานะเดิม (โอน+สลิป) การจองถูกสร้างและกันที่นั่งเสร็จแล้วก่อนถึงตรงนี้
        $route = \App\Payments\Methods::enabled() && $booking->isOpenForPayment() ? 'booking.pay' : 'booking.show';

        return $this->redirectRoute($route, ['token' => $booking->access_token]);
    }

    /**
     * hash ที่ยืนยันไว้บนหน้าสรุป ถ้าข้อมูลตอนนี้ยังตรงกัน ข้อมูลที่ถูกแก้หลังยืนยันคืน null
     * ต้องจำไว้ก่อนตรวจข้อมูล เพราะการตรวจที่ไม่ผ่านจะล้างรอบเรือ
     */
    private function unchangedConfirmation(): ?string
    {
        return hash_equals((string) $this->confirmedHash, $this->fingerprint()) ? $this->confirmedHash : null;
    }

    /**
     * การจองของลูกค้าเอง (แท็บอื่น กดซ้ำ คำตอบแรกหาย) อาจกินที่นั่งจนดูเหมือนเต็ม
     * ถ้ามีการจองที่ยังใช้ได้ของข้อมูลที่ยืนยันไว้ พาไปการจองนั้นโดยไม่แสดง error แล้วคืน true
     */
    private function goToOwnBooking(?string $confirmed): bool
    {
        if (! $existing = $this->activeBooking($confirmed)) {
            return false;
        }
        $this->resetErrorBag();
        $this->notice = null;
        $this->showBooking($existing);

        return true;
    }

    /**
     * BookingService ปฏิเสธ: ปัญหาของขาใด (ที่นั่งไม่พอ/รอบปิด/เส้นทางปิด) ล้างรอบของขานั้นแล้วพาไปเลือกใหม่
     * ปัญหาอื่นอยู่หน้าสรุปพร้อมข้อความ ข้อมูลที่กรอกไว้ไม่หายทั้งสองกรณี
     */
    private function bookingRejected(BookingException $e): void
    {
        if ($e->direction === 'outbound' || ($e->direction === 'return' && $this->isRound())) {
            $out = $e->direction === 'outbound';
            $this->{$out ? 'outTripId' : 'retTripId'} = null;
            $this->step = self::STEP_TRIPS;
            $this->notice = $e->getMessage();
            $this->offerWayBackToSummary();

            return;
        }
        $this->summaryNoticeVariant = 'danger';
        $this->summaryNotice = 'จองไม่สำเร็จ: '.$e->getMessage();
    }

    /**
     * ต่อเวลาหลังหมดเวลา: ตรวจข้อมูลและที่นั่งใหม่ (ไม่พอ → พาไปเลือกรอบใหม่)
     * ราคาเปลี่ยน → แจ้งราคาใหม่ให้ยืนยัน แล้วเริ่มนับใหม่ทั้งสองกรณีที่ยังจองได้
     */
    public function extend(): void
    {
        $this->resetErrorBag();
        $this->notice = $this->summaryNotice = null;
        if ($this->step !== self::STEP_SUMMARY) {
            return;
        }
        // หาการจองเดิมก่อนตรวจที่นั่ง (วิธีเดียวกับ pay)
        $confirmed = $this->unchangedConfirmation();
        if ($this->goToOwnBooking($confirmed)) {
            return;
        }
        if (! $this->revalidate()) {
            if (! $this->goToOwnBooking($confirmed)) {
                $this->offerWayBackToSummary();
            }

            return;
        }
        if ($this->priceChanged()) {
            return;
        }
        $this->enterSummary();
    }

    /** ถูกส่งออกจากหน้าสรุปให้ไปแก้: แสดงปุ่ม "กลับไปหน้าสรุป" เหมือนมาจากลิงก์แก้ไข (กดแล้วตรวจทุกขั้นซ้ำ) */
    private function offerWayBackToSummary(): void
    {
        $this->editing = true;
    }

    /** ราคาที่คำนวณใหม่ไม่ตรงกับที่แสดง: แสดงราคาใหม่ เริ่มนับใหม่ และให้ผู้ใช้กดยืนยันอีกครั้ง */
    private function priceChanged(): bool
    {
        if ($this->shownTotal === $this->currentQuote()->total) {
            return false;
        }
        $this->askToConfirmNewPrice();

        return true;
    }

    private function askToConfirmNewPrice(): void
    {
        $old = (int) $this->shownTotal;
        $this->enterSummary();
        $this->summaryNoticeVariant = 'warning';
        $this->summaryNotice = 'ราคาเปลี่ยนจาก '.number_format($old).' บาท เป็น '.number_format((int) $this->shownTotal).' บาท กรุณาตรวจสอบยอดใหม่ก่อนกดชำระเงิน';
    }

    /**
     * ตรวจข้อมูลทุกขั้นซ้ำฝั่งเซิร์ฟเวอร์ ถ้าไม่ผ่าน พาไปหน้าที่ต้องแก้ (แสดง error ของช่องนั้น)
     * ที่นั่งไม่พอ: checkSeats พาไปเลือกรอบใหม่พร้อมข้อความแจ้งเอง
     */
    private function revalidate(): bool
    {
        $checks = [
            [self::STEP_TRIPS, 1, fn () => $this->validateBoat()],
            [self::STEP_TRIPS, 1, fn () => $this->validateOutbound()],
            [self::STEP_TRIPS, 1, fn () => ! $this->isRound() || $this->validateReturn()],
            [self::STEP_BOOKER, 1, fn () => $this->validateBooker()],
            // ผู้โดยสารมาจากหน้าแรก (ล็อก) ไม่มีช่องให้แก้ในฟอร์ม: ตรวจซ้ำเป็นด่านกันค่าเสียก่อนสรุป/จ่าย ไม่ผ่านแจ้งให้ไปแก้ที่หน้าแรก
            [self::STEP_BOOKER, 1, fn () => $this->validatePassengers()],
            [null, null, fn () => $this->checkSeats()],
        ];
        foreach ($checks as [$step, , $check]) {
            if (! $check()) {
                if ($step !== null) {
                    $this->step = $step;
                }

                return false;
            }
        }

        return true;
    }

    /** ข้อมูลการจองที่ผ่านการตรวจแล้ว (normalize แล้ว) ใช้เทียบว่าไม่ถูกแก้หลังยืนยัน */
    private function fingerprint(): string
    {
        return hash('sha256', json_encode([
            $this->tripType, $this->outTripId, $this->isRound() ? $this->retTripId : null,
            $this->contactName, $this->contactPhone, $this->emergencyPhone, $this->contactEmail, $this->arrivalBy,
            $this->adults, $this->children, array_map('intval', $this->childAges), $this->pet,
            $this->dropoffPlace, $this->pickupPlace,
            // สถานะเด็กรายคน (lap/bought/child/adult): ธงซื้อที่นั่งที่ลูกค้าติ๊ก
            // ซื้อที่นั่งต่างกัน = ข้อมูลการจองต่างกัน = idempotency key ต่างกัน
            $this->passengerPlan()->childStatuses,
        ], JSON_UNESCAPED_UNICODE));
    }

    /** ข้อมูลสำหรับ BookingService::create จาก state ที่ผ่าน revalidate() แล้ว */
    private function bookingData(): array
    {
        return [
            'outbound_trip_id' => $this->outTripId,
            'return_trip_id' => $this->isRound() ? $this->retTripId : null,
            'passengers' => $this->totalPax,
            'contact_name' => $this->contactName,
            'contact_phone' => $this->contactPhone,
            'contact_email' => $this->contactEmail,
            'emergency_phone' => $this->emergencyPhone,
            'arrival_by' => $this->arrivalBy,
            'has_pet' => $this->pet === 'yes',
            'dropoff_place' => $this->dropoffPlace,
            'pickup_place' => $this->pickupPlace,
            'child_ages' => $ages = array_map('intval', $this->childAges),
            // ส่งรายการที่ลูกค้าติ๊ก (ตัดค่าที่ใช้ไม่ได้ทิ้ง) BookingService ตรวจซ้ำอีกครั้ง
            'child_buy' => app(PriceCalculator::class)->validBuy($ages, $this->childBuy),
            'idempotency_key' => $this->idempotencyKey(),
        ];
    }

    /**
     * การจองเดียวกัน (ข้อมูลเดียวกัน ใน session เดียวกัน) ได้ key เดียวกัน: กดซ้ำหรือเปิดสองแท็บ
     * BookingService จะคืนการจองเดิมแทนการสร้างใหม่ (ทั้งแบบต่อเนื่องและพร้อมกัน)
     * ถ้าการจองของ key นั้นใช้ไม่ได้แล้ว (หมดอายุ/ยกเลิก/เลยเวลากันที่นั่งโดยยังไม่แจ้งโอน) ต่อ key ด้วย id ของการจองนั้น เพื่อจองใหม่ได้
     */
    private function idempotencyKey(): string
    {
        return $this->resolveKey($this->fingerprint())[0];
    }

    /** การจองที่ยังใช้ได้ของข้อมูลชุดนี้ (hash ของข้อมูลที่ยืนยันไว้) ใน session นี้ ไม่มีคืน null */
    private function activeBooking(?string $fingerprint): ?Booking
    {
        return $fingerprint === null ? null : $this->resolveKey($fingerprint)[1];
    }

    /** @return array{string, ?Booking} key ที่ต้องใช้ และการจองที่ยังใช้ได้ของ key นั้น (ถ้ามี) */
    private function resolveKey(string $fingerprint): array
    {
        $key = hash('sha256', session()->getId().'|'.$fingerprint);
        while (($existing = Booking::where('idempotency_key', $key)->first()) && ! $this->stillActive($existing)) {
            $key = hash('sha256', $key.'|'.$existing->id);
        }

        return [$key, $existing];
    }

    private function stillActive(Booking $booking): bool
    {
        // แจ้งโอนแล้ว (submitted) ไม่ถูกหมดเวลา (expireDue ข้าม) และยังถือที่นั่งอยู่ จึงนับว่าใช้ได้แม้เลย expires_at
        return $booking->booking_status === 'confirmed'
            || ($booking->booking_status === 'pending' && $booking->seats_released_at === null
                && ($booking->payment_status === 'submitted' || $booking->expires_at?->isFuture()));
    }

    private function currentQuote(): PriceQuote
    {
        $out = $this->outTripId ? Trip::find($this->outTripId) : null;
        $ret = $this->retTripId ? Trip::find($this->retTripId) : null;

        return $this->quote($out, $ret);
    }

    /** วินาทีที่เหลือ ตัดสินจากเวลาเริ่มที่เก็บฝั่งเซิร์ฟเวอร์ (ตัวนับในเบราว์เซอร์แสดงผลอย่างเดียว) */
    private function secondsLeft(): int
    {
        if ($this->summaryStartedAt === null) {
            return 0;
        }

        return max(0, $this->summaryStartedAt + (int) config('ferry.payment_window_minutes') * 60 - now()->getTimestamp());
    }

    // ---------- แสดงผล ----------

    public function render()
    {
        // ที่นั่งของการจองที่หมดเวลาถูกคืนก่อนแสดงจำนวนที่นั่ง (ไม่เกิน 1 ครั้ง/นาที ไม่ต้องรอ cron)
        app(\App\Services\BookingService::class)->expireDueThrottled();
        $screens = self::SCREENS;
        $screen = self::STEP_SCREEN[$this->step];

        $outRoute = $this->outboundRoute();
        $retRoute = $this->isRound() ? $this->returnRoute() : null;
        $outTrip = $this->outTripId ? Trip::find($this->outTripId) : null;
        $retTrip = $this->retTripId ? Trip::find($this->retTripId) : null;

        $position = array_search($screen, $screens, true) + 1;
        // ป้ายบนหัวเป็นขั้นของ flow x/4 เสมอ
        $header = ['step' => $position, 'total' => count($screens), 'tones' => array_map(fn ($s) => self::TONES[$s], $screens)];

        return view('livewire.reserve.wizard', [
            'header' => $header,
            'position' => $position,
            'total' => count($screens),
            'tone' => self::TONES[$screen],
            'title' => self::TITLES[$screen],
            'arrivalPlace' => $this->arrivalPlace(),
            'searchUrl' => $this->searchUrl($outRoute),
            // วันที่ที่พิมพ์ผิดรูปแบบ (ยังไม่ผ่านการตรวจ) ต้องไม่ทำให้แถบสรุปล้ม
            'outDateLabel' => ($d = $this->parseDate($this->outDate)) ? date_numeric($d) : '-',
            'retDateLabel' => ($d = $this->parseDate($this->retDate)) ? date_numeric($d) : '-',
            'outRoute' => $outRoute,
            'retRoute' => $retRoute,
            'outTrip' => $outTrip,
            'retTrip' => $retTrip,
            'outSlots' => $this->step === self::STEP_TRIPS ? $this->slots($outRoute, $this->outDate, $this->outTripId) : collect(),
            // รอบขากลับแสดงทันทีแม้ยังไม่เลือกขาไป เลือกขาไปแล้วรอบที่ออกก่อนเรือขาไปถึงจะกดไม่ได้
            'retSlots' => $this->step === self::STEP_TRIPS && $this->isRound() ? $this->slots($retRoute, $this->retDate, $this->retTripId, $outTrip) : collect(),
            'today' => today()->toDateString(),
            'maxDate' => $this->maxDate()->toDateString(),
            'maxPax' => $this->maxPax(),
            'seatsUsed' => $this->seatsNeeded(),
            'childMaxAge' => $this->childMaxAge(),
            'quote' => $screen === 'summary' ? $this->quote($outTrip, $retTrip) : null,
            'secondsLeft' => $secondsLeft = $screen === 'summary' ? $this->secondsLeft() : null,
            'expired' => $secondsLeft === 0,
            'arrivalLabels' => Booking::ARRIVAL_LABELS,
        ])->layout('components.layouts.mobile', ['title' => self::TITLES[$screen].' — เรือไปเกาะ', 'wide' => true]); // wide: เปลือก responsive (มือถือหน้าตาเดิม)
    }

    /**
     * ราคาสำหรับหน้าสรุป จากตัวคำนวณเดียวกับที่ใช้ตอนสร้างการจอง (แสดงผลเท่านั้น ยอดจริงคำนวณใหม่ตอนจอง)
     * อายุเด็กผ่านการตรวจในฟอร์มผู้จอง แล้ว
     */
    private function quote(?Trip $outTrip, ?Trip $retTrip): PriceQuote
    {
        $trips = ['outbound' => $outTrip, 'return' => $this->isRound() ? $retTrip : null];
        foreach (array_filter($trips) as $trip) {
            $trip->loadMissing('route');
        }

        return app(PriceCalculator::class)->quotePlan($trips, $this->passengerPlan());
    }

    /**
     * ปุ่มรอบของวันนั้นจากฐานข้อมูลจริง: [trip, state, note]
     * state: full (ออกแล้ว/เต็ม/ออกก่อนเรือขาไปถึง กดไม่ได้), selected, default
     * ที่นั่งเหลือน้อยกว่าจำนวนผู้โดยสาร (รู้ตอนกรอกฟอร์มผู้จอง ก่อนหน้านั้นนับเป็น 1 คน) กดไม่ได้
     */
    private function slots(?Route $route, ?string $date, ?int $selectedId, ?Trip $after = null): Collection
    {
        if (! $route || ! $this->parseDate($date)) {
            return collect();
        }

        $seats = $this->seatsNeeded();

        return $this->opts()->tripsOn($route, $date)->map(function (Trip $t) use ($selectedId, $after, $seats) {
            [$state, $note] = match (true) {
                $t->departs_at->lte(now()) => ['full', 'ออกแล้ว'],
                $t->seats_left <= 0 => ['full', 'เต็ม'],
                $t->seats_left < $seats => ['full', 'ที่นั่งไม่พอ (เหลือ '.$t->seats_left.')'],
                $after && $t->departs_at->lt($after->arrives_at) => ['full', new \Illuminate\Support\HtmlString('ออกก่อนเรือขาไปถึง <span class="whitespace-nowrap">('.e($after->arrives_at->format('H:i')).')</span>')],
                $t->id === $selectedId => ['selected', 'ว่าง '.$t->seats_left.' ที่'],
                default => ['default', 'ว่าง '.$t->seats_left.' ที่'],
            };

            return ['trip' => $t, 'state' => $state, 'note' => $note];
        });
    }
}
