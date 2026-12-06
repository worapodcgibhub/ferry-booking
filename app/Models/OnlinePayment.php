<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OnlinePayment extends Model
{
    protected $guarded = [];
    protected $casts = [
        'expires_at' => 'datetime', 'paid_at' => 'datetime', 'confirmed_at' => 'datetime', 'last_synced_at' => 'datetime',
        'refund_required_at' => 'datetime', 'refunded_at' => 'datetime',
    ];

    /** ยังรอผลจาก Omise (ต้อง sync ต่อ) */
    public const OPEN = ['creating', 'pending', 'abandoned'];

    public const REFUND_REASONS = [
        'cancelled' => 'จ่ายสำเร็จหลังการจองถูกยกเลิก',
        'cancelled_paid' => 'การจองที่ชำระออนไลน์แล้วถูกยกเลิก',
        'no_seats' => 'จ่ายสำเร็จหลังหมดเวลาถือที่นั่ง และที่นั่งไม่พอแล้ว',
        'duplicate' => 'จ่ายซ้ำ (การจองยืนยันด้วยการชำระอื่นไปแล้ว)',
        'mismatch' => 'ยอด/สกุลเงิน/ข้อมูลจาก Omise ไม่ตรงกับการจอง',
        'departed' => 'จ่ายสำเร็จหลังเรือออกแล้ว (เลยเวลาตัดรับจอง) จึงไม่ยืนยันการจอง',
        'not_open' => 'จ่ายสำเร็จแต่การจองยืนยันไม่ได้',
    ];

    public function booking() { return $this->belongsTo(Booking::class); }
    public function refunder() { return $this->belongsTo(User::class, 'refunded_by'); }

    public const STATUS_LABELS = [
        'creating' => 'กำลังสร้างรายการ', 'pending' => 'รอชำระเงิน', 'abandoned' => 'เลิกใช้ (เปลี่ยนวิธี) · ยังตรวจต่อ',
        'verified' => 'ชำระแล้ว ยืนยันการจองแล้ว', 'failed' => 'ล้มเหลว', 'expired' => 'หมดอายุ',
        'refund_required' => 'ต้องคืนเงิน', 'refunded' => 'คืนเงินแล้ว',
    ];

    public function getAmountBahtAttribute(): int { return intdiv($this->amount_satang, 100); }
    public function needsRefund(): bool { return $this->status === 'refund_required'; }
    public function isOpen(): bool { return in_array($this->status, self::OPEN, true); }
    public function getMethodLabelAttribute(): string { return \App\Payments\Methods::label($this->method); }
}
