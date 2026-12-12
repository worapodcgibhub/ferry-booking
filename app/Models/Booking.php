<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    protected $guarded = [];
    protected $casts = [
        'expires_at' => 'datetime', 'seats_released_at' => 'datetime', 'confirmed_at' => 'datetime',
        'has_pet' => 'boolean', 'child_ages' => 'array',
        'child_seats' => 'array', 'child_charge_start_age' => 'integer',
    ];

    /** "มาโดย" ของผู้จอง */
    public const ARRIVAL_LABELS = ['car' => 'ขับรถ', 'plane' => 'เครื่องบิน', 'tour_bus' => 'รถทัวร์'];

    public const BOOKING_LABELS = [
        'pending' => 'รอดำเนินการ', 'confirmed' => 'ยืนยันแล้ว', 'cancelled' => 'ยกเลิก', 'expired' => 'หมดเวลา',
    ];
    public const PAYMENT_LABELS = [
        'unpaid' => 'ยังไม่แจ้งโอน', 'submitted' => 'รอตรวจยอด', 'verified' => 'ตรวจยอดแล้ว', 'rejected' => 'ยอดไม่ตรง/ขอหลักฐานใหม่',
    ];

    /** เบอร์โทรเทียบกันได้: ตัดทุกอย่างที่ไม่ใช่ตัวเลข และแปลง +66 / 66 นำหน้าเป็น 0 */
    public static function normalizePhone(?string $phone): string
    {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if (str_starts_with($d, '66') && strlen($d) >= 11) {
            $d = '0'.substr($d, 2);
        }

        return $d;
    }

    /**
     * เด็กเล็กของการจองนี้ตาม child_seats ที่แช่แข็งไว้: lap = นั่งตัก (ฟรี), bought = ซื้อที่นั่ง (ราคาเด็ก) ส่วน 'auto' ของการจองก่อน C5 (ระบบซื้อให้) นับเป็น bought ตาม snapshot
     * การจองเก่า (child_seats เป็น null) ได้ 0 ทั้งคู่ = แสดงตามกฎเดิม
     *
     * @return array{lap: int, bought: int}
     */
    public function childSeatCounts(): array
    {
        $s = $this->child_seats ?? [];

        return [
            'lap' => count(array_keys($s, 'lap', true)),
            'bought' => count(array_keys($s, 'bought', true)) + count(array_keys($s, \App\Support\PassengerPlan::LEGACY_AUTO, true)),
        ];
    }

    /** ข้อความจำนวนผู้โดยสาร: "ผู้โดยสาร N คน" และ "(ใช้ M ที่นั่ง)" เมื่อที่นั่งที่กัน (ต่อขา) ไม่เท่าจำนวนคน (มีเด็กเล็กนั่งตัก) */
    public function passengerSummary(): string
    {
        $seats = (int) $this->legs->first()?->passengers;
        $text = 'ผู้โดยสาร '.(int) $this->passengers.' คน';

        return $seats > 0 && $seats !== (int) $this->passengers ? $text.' (ใช้ '.$seats.' ที่นั่ง)' : $text;
    }

    public function legs() { return $this->hasMany(BookingLeg::class)->orderBy('id'); }
    public function payments() { return $this->hasMany(Payment::class)->latest('id'); }
    public function onlinePayments() { return $this->hasMany(OnlinePayment::class)->latest('id'); }

    public function getBookingStatusLabelAttribute(): string { return self::BOOKING_LABELS[$this->booking_status] ?? $this->booking_status; }
    public function getPaymentStatusLabelAttribute(): string { return self::PAYMENT_LABELS[$this->payment_status] ?? $this->payment_status; }

    public function isOpenForPayment(): bool
    {
        return $this->booking_status === 'pending'
            && in_array($this->payment_status, ['unpaid', 'rejected'], true)
            && $this->expires_at?->isFuture();
    }
}
