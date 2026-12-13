<?php

namespace App\Services;

use App\Exceptions\BookingException;
use App\Exceptions\PriceChangedException;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingReceivedMail;
use App\Models\Booking;
use App\Models\BookingLeg;
use App\Models\Payment;
use App\Models\Trip;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class BookingService
{
    /** ข้อความในหมายเหตุภายในเมื่อส่งอีเมลไม่สำเร็จ หลังบ้านใช้ข้อความนี้ตัดสินว่าจะขึ้นคำเตือนหรือไม่ */
    public const MAIL_FAILED = 'ส่งอีเมลไม่สำเร็จ ติดต่อลูกค้าเอง';

    public function __construct(private PriceCalculator $prices, private BookingReference $references) {}

    /**
     * สร้างการจอง และกันที่นั่งครบทุกขาในธุรกรรมเดียว
     * $data: outbound_trip_id, return_trip_id?, passengers, contact_name, contact_phone, contact_email, idempotency_key
     *        + ข้อมูลผู้จองเพิ่มเติม (ไม่บังคับ) ดู bookerDetails()
     *        + expected_total? ยอดที่ลูกค้ายืนยัน ถ้ายอดในธุรกรรมไม่ตรง โยน PriceChangedException และไม่สร้างการจอง
     */
    public function create(array $data): Booking
    {
        $this->expireDue();

        if ($existing = Booking::where('idempotency_key', $data['idempotency_key'])->first()) {
            return $existing;
        }

        $passengers = (int) $data['passengers'];
        if ($passengers < 1 || $passengers > config('ferry.max_passengers')) {
            throw new BookingException('จำนวนผู้โดยสารต้องอยู่ระหว่าง 1 ถึง '.config('ferry.max_passengers').' คน');
        }
        // อายุเด็กรายคน (ไม่ส่ง = ผู้ใหญ่ทุกคน เช่นหน้า /book เดิม) ที่เหลือจากจำนวนผู้โดยสารคือผู้ใหญ่
        // ตรวจทั้งหมดก่อนเริ่มธุรกรรม: ข้อมูลผิดไม่กันที่นั่งและไม่ออกเลขจอง
        $this->assertChildAges($data['child_ages'] ?? null);
        $details = $this->bookerDetails($data);
        $childAges = $details['child_ages'] ?? [];
        if (count($childAges) > $passengers) {
            throw new BookingException('จำนวนเด็กมากกว่าจำนวนผู้โดยสาร');
        }
        // กฎเด็กเล็ก: plan เดียวใช้ทั้งกันที่นั่งและคิดเงิน (คำนวณใหม่ที่นี่เสมอ ไม่เชื่อยอดจากหน้าเว็บ)
        $plan = $this->passengerPlan($passengers - count($childAges), $childAges, $data['child_buy'] ?? []);
        if ($plan->adults < 1) {
            throw new BookingException('ต้องมีผู้ใหญ่ (อายุ '.((int) config('ferry.child_max_age') + 1).' ปีขึ้นไป) อย่างน้อย 1 คนต่อการจอง');
        }

        try {
            $created = DB::transaction(function () use ($data, $passengers, $details, $plan) {
                // ออกเลขจองเป็นคำสั่งแรกของธุรกรรม: ได้ exclusive lock ของตัวนับรายวันก่อนอ่านหรือล็อกอย่างอื่น
                // ลำดับล็อกจึงเหมือนกันทุกคำขอ (ตัวนับ → รอบเรือเรียงตาม id) และไม่มีการอ่านแบบธรรมดาก่อนล็อก
                // ซึ่งบน MariaDB (snapshot isolation) จะตอบ 1020 "Record has changed since last read"
                // ธุรกรรมล้ม = เลขถูกย้อนคืน (การจองที่ล้มเหลวไม่กินเลข)
                $reference = $this->references->next();

                // ล็อกแถวรอบเรือ (เรียงตาม id กัน deadlock) ก่อนอ่านหรือแก้อย่างอื่น
                $ids = array_values(array_unique(array_filter([(int) $data['outbound_trip_id'], (int) ($data['return_trip_id'] ?? 0)])));
                $trips = Trip::with('route')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                $outbound = $trips->get((int) $data['outbound_trip_id'])
                    ?? throw new BookingException('ไม่พบรอบเรือขาไป', 'outbound');
                $this->assertRouteActive($outbound, 'outbound');
                $return = null;
                if (! empty($data['return_trip_id'])) {
                    $return = $trips->get((int) $data['return_trip_id'])
                        ?? throw new BookingException('ไม่พบรอบเรือขากลับ', 'return');
                    $this->assertReturnValid($outbound, $return);
                }

                // กันที่นั่งเรียงตาม id เพื่อกัน deadlock เมื่อมีหลายคำขอพร้อมกัน
                $legs = collect(['outbound' => $outbound, 'return' => $return])->filter()
                    ->sortBy(fn (Trip $t) => $t->id);

                // กันเฉพาะที่นั่งที่ใช้จริง (เด็กเล็กนั่งตักไม่ใช้ที่นั่ง)
                foreach ($legs as $direction => $trip) {
                    $this->takeSeats($trip, $plan->seats(), $direction);
                }

                // คำนวณฝั่งเซิร์ฟเวอร์เสมอจากแถวที่ล็อกไว้ ยอดต้องตรงกับที่ลูกค้ายืนยัน (ไม่ตรง = ย้อนธุรกรรมทั้งหมด)
                $quote = $this->prices->quotePlan(['outbound' => $outbound, 'return' => $return], $plan);
                if (isset($data['expected_total']) && (int) $data['expected_total'] !== $quote->total) {
                    throw new PriceChangedException((int) $data['expected_total'], $quote->total);
                }

                $booking = Booking::create([
                    'reference' => $reference,
                    'access_token' => Str::random(48),
                    'idempotency_key' => $data['idempotency_key'],
                    'trip_type' => $return ? 'round' : 'oneway',
                    'contact_name' => trim($data['contact_name']),
                    'contact_phone' => trim($data['contact_phone']),
                    'contact_email' => trim($data['contact_email']),
                    'passengers' => $passengers,
                    'child_seats' => $plan->childStatuses === [] ? null : $plan->childStatuses,
                    'child_charge_start_age' => $plan->startAge,
                    'total_amount' => 0,
                    // ถือที่นั่ง = ต่ำสุดของ hold_minutes กับเวลาก่อนเรือออก (ไม่ถือเลยเวลาออกเดินทางของขาใด)
                    'expires_at' => collect([now()->addMinutes(config('ferry.hold_minutes')), $outbound->departs_at, $return?->departs_at])->filter()->min(),
                ] + $details);

                // แช่แข็งราคาต่อหัวและจำนวนที่คิดเงินไว้กับแต่ละขา
                foreach ($quote->legs as $direction => $price) {
                    BookingLeg::create([
                        'booking_id' => $booking->id, 'direction' => $direction,
                        'trip_id' => ($direction === 'return' ? $return : $outbound)->id,
                        'unit_price' => $price->adultPrice, 'adults' => $price->adults,
                        'children_paid' => $price->childrenPaid, 'child_unit_price' => $price->childPrice,
                        'children_free' => $price->childrenFree,
                        // passengers = ที่นั่งที่กันไว้ (release/retake ใช้ค่านี้), headcount = คนบนเรือรวมเด็กเล็กนั่งตัก
                        'passengers' => $plan->seats(), 'headcount' => $plan->headcount(), 'amount' => $price->amount,
                    ]);
                }
                $booking->update(['total_amount' => $quote->total]);

                return $booking->fresh('legs');
            }, 3); // ชนกันกับคำขออื่น (deadlock) ให้ลองใหม่ได้สูงสุด 3 ครั้ง

            $this->sendMail($created, BookingReceivedMail::class, 'อีเมลรับคำขอจอง');

            return $created;
        } catch (UniqueConstraintViolationException|BookingException $e) {
            // ส่งซ้ำพร้อมกัน: อีกคำขอของ key เดียวกันสร้างการจองไปแล้ว (ชน unique หรือกินที่นั่งที่เหลือไปแล้ว)
            // ธุรกรรมนี้ย้อนกลับแล้ว ให้คืนการจองเดิมแทน error
            if ($existing = Booking::where('idempotency_key', $data['idempotency_key'])->first()) {
                return $existing;
            }
            throw $e;
        }
    }

    /**
     * child_buy: รายการ index (เริ่ม 0) ของเด็กเล็กที่ลูกค้าติ๊กซื้อที่นั่ง ต้องเป็นรายการจำนวนเต็มที่ชี้เด็กเล็กจริง ไม่ซ้ำ
     * ค่าผิดรูปแบบโยน BookingException ก่อนเริ่มธุรกรรม (ไม่กันที่นั่ง ไม่ออกเลขจอง)
     */
    private function passengerPlan(int $adults, array $childAges, mixed $buy): \App\Support\PassengerPlan
    {
        $buy = $buy ?? [];
        if (! is_array($buy) || ! array_is_list($buy)) {
            throw new BookingException('ข้อมูลการซื้อที่นั่งเด็กไม่ถูกต้อง');
        }
        try {
            return $this->prices->plan($adults, $childAges, $buy);
        } catch (\InvalidArgumentException $e) {
            throw new BookingException($e->getMessage());
        }
    }

    /** อายุเด็กต้องเป็นรายการของจำนวนเต็ม 0–120 (int หรือสตริงตัวเลขล้วน) ไม่ส่ง/null = ไม่มีเด็ก */
    private function assertChildAges(mixed $ages): void
    {
        if ($ages === null) {
            return;
        }
        $valid = is_array($ages) && array_is_list($ages);
        foreach ($valid ? $ages : [] as $age) {
            $int = match (true) {
                is_int($age) => $age,
                is_string($age) && ctype_digit($age) => (int) $age,
                default => null,
            };
            if ($int === null || $int < 0 || $int > 120) {
                $valid = false;
                break;
            }
        }
        if (! $valid) {
            throw new BookingException('อายุเด็กไม่ถูกต้อง ต้องเป็นตัวเลขจำนวนเต็ม 0–120 ปี');
        }
    }

    /**
     * ข้อมูลผู้จองเพิ่มเติม (ไม่บังคับ): ส่งมาเฉพาะคีย์ที่มี ที่ไม่ส่งได้ค่าว่าง/ค่าเริ่มต้นของคอลัมน์
     * emergency_phone, arrival_by, has_pet, dropoff_place, pickup_place, child_ages
     */
    private function bookerDetails(array $data): array
    {
        $text = fn (?string $v) => ($v = trim((string) $v)) === '' ? null : $v;
        $map = [
            'emergency_phone' => fn ($v) => $text($v) === null ? null : Booking::normalizePhone($v),
            'arrival_by' => $text,
            'has_pet' => fn ($v) => (bool) $v,
            'dropoff_place' => $text,
            'pickup_place' => $text,
            'child_ages' => fn ($v) => $v === null ? null : array_map('intval', array_values((array) $v)),
        ];
        $out = [];
        foreach ($map as $key => $cast) {
            if (array_key_exists($key, $data)) {
                $out[$key] = $cast($data[$key]);
            }
        }

        return $out;
    }

    /**
     * ส่งแบบ sync หลัง commit แล้วเท่านั้น (ไม่พึ่ง queue worker) ถ้าส่งไม่สำเร็จ: report() จดลงหมายเหตุภายในของการจอง
     * ให้เจ้าหน้าที่เห็นในหลังบ้าน แล้วคืน false โดยไม่โยนต่อ การจอง/การยืนยันยังสำเร็จตามปกติ
     *
     * @param  class-string  $mail  Mailable ที่รับ (Booking, ...$extra) public เพราะ PaymentConfirmer ส่งอีเมลหลังยืนยันด้วยการจ่ายออนไลน์
     */
    public function sendMail(Booking $booking, string $mail, string $label, mixed ...$extra): bool
    {
        try {
            Mail::to($booking->contact_email)->send(new $mail(
                $booking->fresh(['legs.trip.route.origin', 'legs.trip.route.destination']), ...$extra
            ));

            return true;
        } catch (\Throwable $e) {
            // บรรทัดสั้นที่ค้นหาด้วยเลขจองได้ใน storage/logs/laravel.log (โฮสต์ไม่มี SSH เปิดผ่าน File Manager) ไม่ใส่อีเมลลูกค้า
            Log::error("ส่งอีเมลไม่สำเร็จ: {$label} การจอง {$booking->reference}", ['error' => $e::class.': '.$e->getMessage()]);
            report($e);
            $this->noteMailFailure($booking, $label);

            return false;
        }
    }

    /** ต่อท้ายหมายเหตุเดิม ถ้าจดไม่ได้ก็แค่ report() ห้ามทำให้คำขอล้ม */
    private function noteMailFailure(Booking $booking, string $label): void
    {
        try {
            $note = self::MAIL_FAILED." ({$label} ".datetime_numeric(now()).' น.)';
            $old = (string) Booking::whereKey($booking->id)->value('staff_note');
            Booking::whereKey($booking->id)->update(['staff_note' => ltrim($old."\n".$note)]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** ทุกขาต้องเป็นเส้นทางจริงที่ยังเปิดใช้งาน */
    private function assertRouteActive(Trip $trip, string $direction): void
    {
        if (! $trip->route?->is_active) {
            throw new BookingException('เส้นทางนี้ปิดให้บริการแล้ว', $direction);
        }
    }

    /**
     * ขากลับเป็นเส้นทางจริงใดก็ได้ที่เปิดใช้งาน (ไม่บังคับต้องกลับด้านของขาไป เช่น ไปเกาะหนึ่งกลับจากอีกเกาะ)
     * แต่ต้องออกหลังเรือขาไปถึงปลายทาง ซึ่งครอบคลุมทั้งวันกลับก่อนวันไป และวันเดียวกันที่ออกเร็วเกินไป
     */
    private function assertReturnValid(Trip $outbound, Trip $return): void
    {
        $this->assertRouteActive($return, 'return');
        if ($return->departs_at->lt($outbound->arrives_at)) {
            throw new BookingException('รอบขากลับต้องออกเดินทางหลังเรือขาไปถึงปลายทาง', 'return');
        }
    }

    /** กันที่นั่งแบบ atomic: สำเร็จเฉพาะเมื่อยังเหลือพอ จึงไม่มีทางจองเกิน */
    private function takeSeats(Trip $trip, int $passengers, string $direction): void
    {
        $ok = Trip::where('id', $trip->id)
            ->where('status', 'open')
            ->where('departs_at', '>', now())
            ->whereRaw('seats_taken + ? <= capacity', [$passengers])
            ->update(['seats_taken' => DB::raw('seats_taken + '.$passengers)]);

        if ($ok !== 1) {
            $label = $direction === 'return' ? 'ขากลับ' : 'ขาไป';
            throw new BookingException("รอบเรือ{$label}ที่นั่งไม่เพียงพอหรือปิดจองแล้ว กรุณาเลือกรอบใหม่", $direction);
        }
    }

    /**
     * ใช้เฉพาะการจ่ายออนไลน์ที่สำเร็จ "หลังหมดเวลาถือที่นั่งเอง" (booking_status = expired): กันที่นั่งใหม่ทุกขาแบบ atomic เดียวกับตอนจอง
     * ต้องเรียกในธุรกรรมที่ล็อกขาและรอบเรือไว้แล้ว (ลำดับเดียวกับ release) โยน BookingException ถ้ารอบเต็ม/ปิด/เส้นทางปิด
     * ธุรกรรมย่อยย้อนกลับที่นั่งที่กันไปแล้วทั้งหมด ผู้เรียกเป็นคนตั้งสถานะการจองต่อเมื่อสำเร็จ
     */
    public function retakeSeatsForPaidBooking(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            $legs = BookingLeg::where('booking_id', $booking->id)->orderBy('trip_id')->get();
            foreach ($legs as $leg) {
                $trip = Trip::with('route')->findOrFail($leg->trip_id);
                $this->assertRouteActive($trip, $leg->direction);
                $this->takeSeats($trip, (int) $leg->passengers, $leg->direction);
            }
        });
    }

    /** คืนที่นั่งครบทุกขา "ครั้งเดียว" ไม่ว่าจะถูกเรียกซ้ำกี่ครั้ง */
    public function release(Booking $booking, string $newStatus): bool
    {
        return DB::transaction(function () use ($booking, $newStatus) {
            // ล็อกขาของการจองและแถวรอบเรือก่อน (ลำดับเดียวกับตอนจอง: รอบเรือเรียงตาม id) แล้วค่อยปิดสถานะและคืนที่นั่ง
            $legs = BookingLeg::where('booking_id', $booking->id)->orderBy('trip_id')->lockForUpdate()->get();
            Trip::whereIn('id', $legs->pluck('trip_id'))->orderBy('id')->lockForUpdate()->get();

            $claimed = Booking::where('id', $booking->id)
                ->whereNull('seats_released_at')
                ->whereIn('booking_status', ['pending', 'confirmed'])
                ->update(['booking_status' => $newStatus, 'seats_released_at' => now()]);

            if ($claimed !== 1) {
                return false;
            }

            foreach ($legs as $leg) {
                $n = (int) $leg->passengers;
                Trip::where('id', $leg->trip_id)->update([
                    'seats_taken' => DB::raw("CASE WHEN seats_taken >= {$n} THEN seats_taken - {$n} ELSE 0 END"),
                ]);
            }

            return true;
        }, 3);
    }

    /** คีย์กันเรียกคืนที่นั่งถี่เกินไป และความถี่สูงสุด (วินาที) */
    public const EXPIRE_THROTTLE_KEY = 'ferry:expire-due-throttle';

    public const EXPIRE_THROTTLE_SECONDS = 60;

    /**
     * คืนที่นั่งของรายการที่หมดเวลาแล้ว แต่ไม่เกิน 1 ครั้งต่อนาที (ไว้เรียกตอนแสดงหน้าที่มีตัวเลขที่นั่ง เพื่อไม่ต้องรอ cron)
     * Cache::add เป็น atomic (file/database/redis) คำขอที่แพ้จะข้ามทันที (ไม่ query เพิ่ม) การคืนซ้ำปลอดภัยอยู่แล้วเพราะ
     * release() ยึดสถานะด้วย seats_released_at ภายในธุรกรรม ถ้า cache ใช้ไม่ได้หรือคืนไม่สำเร็จ หน้าเว็บต้องไม่พัง
     */
    public function expireDueThrottled(): int
    {
        try {
            if (! Cache::add(self::EXPIRE_THROTTLE_KEY, 1, self::EXPIRE_THROTTLE_SECONDS)) {
                return 0;
            }

            return $this->expireDue();
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    /** ปล่อยที่นั่งของรายการที่เลยเวลาโดยยังไม่แจ้งโอน (รายการที่แนบสลิปแล้วไม่ถูกหมดเวลา) */
    public function expireDue(): int
    {
        $count = 0;
        Booking::where('booking_status', 'pending')
            ->whereIn('payment_status', ['unpaid', 'rejected'])
            ->where('expires_at', '<', now())
            ->whereNull('seats_released_at')
            ->each(function (Booking $b) use (&$count) {
                $count += (int) $this->release($b, 'expired');
            });

        return $count;
    }

    public function cancel(Booking $booking, User $by, ?string $reason = null): void
    {
        if (! in_array($booking->booking_status, ['pending', 'confirmed'], true)) {
            throw new BookingException('รายการนี้ยกเลิกไม่ได้แล้ว');
        }
        $refund = null;
        // คืนที่นั่ง + หมายเหตุ + ธงต้องคืนเงินอยู่ในธุรกรรมเดียวกัน (ล้มกลางทาง = ไม่มีสถานะครึ่งๆ กลางๆ)
        DB::transaction(function () use ($booking, $reason, &$refund) {
            $this->release($booking, 'cancelled');
            Booking::where('id', $booking->id)->update(['staff_note' => $reason]);
            // ยกเลิกการจองที่ลูกค้าจ่ายออนไลน์สำเร็จแล้ว: ห้ามเงียบ ทำเครื่องหมายต้องคืนเงินให้แอดมินเห็น
            $refund = \App\Models\OnlinePayment::where('booking_id', $booking->id)->where('status', 'verified')->lockForUpdate()->first();
            $refund?->update(['status' => 'refund_required', 'refund_reason' => 'cancelled_paid', 'refund_required_at' => now()]);
        }, 3);

        if ($refund) {
            // ส่งหลัง commit เท่านั้น (ล้ม = จดหมายเหตุให้แอดมินเห็น ไม่กระทบการยกเลิก)
            $this->sendMail($booking->fresh(), \App\Mail\PaymentRefundMail::class, 'อีเมลแจ้งคืนเงิน', 'cancelled_paid', intdiv((int) $refund->amount_satang, 100));
        }
    }

    public function submitPayment(Booking $booking, int $amount, CarbonInterface $transferredAt, UploadedFile $slip): Payment
    {
        return DB::transaction(function () use ($booking, $amount, $transferredAt, $slip) {
            // ปิดสถานะก่อนบันทึก เพื่อกันการกดส่งซ้ำ
            $claimed = Booking::where('id', $booking->id)
                ->where('booking_status', 'pending')
                ->whereIn('payment_status', ['unpaid', 'rejected'])
                ->where('expires_at', '>', now())
                ->update(['payment_status' => 'submitted']);

            if ($claimed !== 1) {
                throw new BookingException('รายการนี้ไม่สามารถแจ้งโอนได้ (หมดเวลา ยกเลิก หรือแจ้งโอนแล้ว)');
            }

            $path = $slip->store('slips/'.$booking->reference, 'local'); // ส่วนตัว ไม่เปิดสาธารณะ

            return Payment::create([
                'booking_id' => $booking->id,
                'reported_amount' => $amount,
                'transferred_at' => $transferredAt,
                'slip_path' => $path,
            ]);
        });
    }

    /**
     * ทีมงานยืนยันหลังตรวจว่าเงินเข้าบัญชีแล้ว (ยืนยันได้แม้เลยเวลาโอน ถ้ามีสลิปส่งทัน)
     * คืน false เมื่อยืนยันแล้วแต่ส่งอีเมลยืนยันไม่สำเร็จ
     */
    public function confirm(Booking $booking, User $by): bool
    {
        DB::transaction(function () use ($booking, $by) {
            $claimed = Booking::where('id', $booking->id)
                ->where('booking_status', 'pending')
                ->where('payment_status', 'submitted')
                ->update(['booking_status' => 'confirmed', 'payment_status' => 'verified', 'confirmed_at' => now(), 'expires_at' => null]);

            if ($claimed !== 1) {
                throw new BookingException('ยืนยันไม่ได้: รายการต้องอยู่ในสถานะรอตรวจยอด');
            }

            Payment::where('booking_id', $booking->id)->where('status', 'submitted')
                ->update(['status' => 'verified', 'reviewed_by' => $by->id, 'reviewed_at' => now()]);
        });

        return $this->sendMail($booking, BookingConfirmedMail::class, 'อีเมลยืนยันการจอง');
    }

    /** ยอดไม่ตรง: บันทึกเหตุผลและเปิดให้ลูกค้าส่งหลักฐานใหม่ */
    public function requestNewEvidence(Booking $booking, User $by, string $reason): void
    {
        if (trim($reason) === '') {
            throw new BookingException('กรุณาระบุเหตุผลที่ขอหลักฐานใหม่');
        }

        DB::transaction(function () use ($booking, $by, $reason) {
            $claimed = Booking::where('id', $booking->id)
                ->where('booking_status', 'pending')
                ->where('payment_status', 'submitted')
                ->update([
                    'payment_status' => 'rejected',
                    'expires_at' => now()->addMinutes(config('ferry.evidence_minutes')),
                ]);

            if ($claimed !== 1) {
                throw new BookingException('ทำรายการไม่ได้: รายการต้องอยู่ในสถานะรอตรวจยอด');
            }

            Payment::where('booking_id', $booking->id)->where('status', 'submitted')
                ->update(['status' => 'rejected', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $reason]);
        });
    }

    /** ข้อความสำหรับเจ้าหน้าที่คัดลอกไปส่งทาง LINE */
    public function lineMessage(Booking $booking): string
    {
        $booking->loadMissing('legs.trip.route.origin', 'legs.trip.route.destination');
        $lines = ['เรือไปเกาะ ยืนยันการจองแล้ว ✅', "เลขจอง: {$booking->reference}", "ผู้จอง: {$booking->contact_name}", 'จำนวน: '.$booking->passengers.' คน'.(($seats = (int) $booking->legs->first()?->passengers) > 0 && $seats !== (int) $booking->passengers ? " (ใช้ {$seats} ที่นั่ง)" : '')];
        // เด็กเล็ก: นั่งกับผู้ปกครอง (ฟรี) แยกจากที่ซื้อที่นั่ง (ราคาเด็ก) การจองเก่าไม่มีข้อมูลนี้ จึงไม่แสดง
        $kids = $booking->childSeatCounts();
        if ($kids['lap'] > 0) {
            $lines[] = "เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง): {$kids['lap']} คน";
        }
        if ($kids['bought'] > 0) {
            $lines[] = "เด็กเล็กซื้อที่นั่ง (ราคาเด็ก): {$kids['bought']} คน";
        }
        foreach ($booking->legs as $leg) {
            $t = $leg->trip;
            $lines[] = ($leg->direction === 'return' ? 'ขากลับ' : 'ขาไป').': '.datetime_numeric($t->departs_at).' '.$t->route->label;
            $lines[] = '  ท่าขึ้นเรือ: '.$t->route->origin->name.($t->route->origin->boarding_point ? ' ('.$t->route->origin->boarding_point.')' : '');
        }
        $lines[] = 'ยอดรวม: '.number_format($booking->total_amount).' บาท';
        $lines[] = 'กรุณามาถึงท่าก่อนเวลาเรือออกอย่างน้อย 30 นาที';

        return implode("\n", $lines);
    }
}
