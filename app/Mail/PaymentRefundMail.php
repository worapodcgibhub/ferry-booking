<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** แจ้งลูกค้าว่าได้รับเงินแล้วแต่ยืนยันการจองไม่ได้ ($reason: no_seats | cancelled | duplicate | mismatch | not_open) ทีมงานจะคืนเงิน */
class PaymentRefundMail extends Mailable
{
    public function __construct(public Booking $booking, public string $reason = 'no_seats', public int $amount = 0) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'ได้รับเงินแล้วแต่ยืนยันการจองไม่ได้ ทีมงานจะคืนเงิน เลขจอง '.$this->booking->reference);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.payment-refund');
    }
}
