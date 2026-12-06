<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * แจ้งลูกค้าเรื่องเงินที่ได้รับแล้วแต่ต้องตรวจสอบ/คืน
 * $reason: no_seats | cancelled | cancelled_paid | duplicate (การจองยืนยันแล้ว รายการชำระซ้ำจะคืน) | departed (จ่ายหลังเรือออก ทีมงานจะตรวจสอบและติดต่อกลับ) | mismatch | not_open
 */
class PaymentRefundMail extends Mailable
{
    public function __construct(public Booking $booking, public string $reason = 'no_seats', public int $amount = 0) {}

    public function envelope(): Envelope
    {
        $ref = $this->booking->reference;

        return new Envelope(subject: match ($this->reason) {
            'duplicate' => 'การจองยืนยันแล้ว รายการชำระซ้ำจะได้รับเงินคืน เลขจอง '.$ref,
            'departed' => 'ได้รับเงินหลังเรือออกแล้ว ทีมงานจะตรวจสอบและติดต่อกลับ เลขจอง '.$ref,
            'cancelled_paid' => 'การจองถูกยกเลิก ทีมงานจะคืนเงินที่ชำระแล้ว เลขจอง '.$ref,
            default => 'ได้รับเงินแล้วแต่ยืนยันการจองไม่ได้ ทีมงานจะคืนเงิน เลขจอง '.$ref,
        });
    }

    public function content(): Content
    {
        return new Content(view: 'mail.payment-refund');
    }
}
