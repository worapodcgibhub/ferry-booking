<?php

namespace App\Services;

use App\Exceptions\BookingException;
use App\Mail\BookingConfirmedMail;
use App\Mail\PaymentRefundMail;
use App\Models\Booking;
use App\Models\BookingLeg;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\Trip;
use App\Payments\Charge;
use App\Payments\GatewayException;
use App\Payments\OmiseConfig;
use App\Payments\PaymentGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * จุดเดียวที่ตัดสินว่า "เงินเข้าแล้วหรือยัง" ทุกทาง (webhook, polling, ปุ่มตรวจสอบ, หน้า return, คำสั่ง reconcile) เรียกที่นี่
 *
 * กฎเหล็ก: ไม่เชื่อ query string, ไม่เชื่อ payload ของ webhook ดึง charge จาก Omise ด้วยรหัสที่เราเก็บไว้เองแล้วตรวจก่อนเสมอ
 *   status=successful, paid=true, amount/currency ตรงกับการจองในฐานข้อมูล, metadata (booking/payment) ตรงกัน
 * ทำซ้ำได้ไม่เกิดผลซ้ำ: ธุรกรรมล็อกขา→รอบเรือ→การจอง→แถวชำระเงิน (ลำดับเดียวกับ BookingService::release) และ charge_id เป็น unique
 */
class PaymentConfirmer
{
    public function __construct(private PaymentGateway $gateway, private BookingService $bookings) {}

    /** ดึงสถานะล่าสุดจาก Omise แล้วนำไปใช้ คืนแถวล่าสุด (ถ้า Omise ถามไม่ได้ ไม่เปลี่ยนอะไร) */
    public function sync(OnlinePayment|int $payment): OnlinePayment
    {
        $p = $payment instanceof OnlinePayment ? $payment->fresh() : OnlinePayment::findOrFail($payment);
        if ($p === null || ! $p->charge_id || in_array($p->status, ['verified', 'refund_required', 'refunded'], true)) {
            return $p ?? throw new \RuntimeException('payment missing');
        }

        try {
            $charge = $this->gateway->retrieveCharge($p->charge_id);
        } catch (GatewayException $e) {
            // ถามไม่ได้ชั่วคราว: คงสถานะเดิม รอบถัดไป (poll/ปุ่ม/cron) จะลองใหม่ ห้ามถือว่าล้มเหลว
            Log::warning('sync ไม่สำเร็จ online_payment #'.$p->id.': '.OmiseConfig::redact($e->getMessage()));

            return $p;
        }

        return $this->apply($p->id, $charge);
    }

    /** ใช้ผล charge ที่ดึงมาแล้ว (เปิดให้เทสต์/คำสั่งอื่นเรียก แต่ charge ต้องมาจาก retrieveCharge ของเราเอง ไม่ใช่ payload ภายนอก) */
    public function apply(int $paymentId, Charge $charge): OnlinePayment
    {
        $pre = OnlinePayment::findOrFail($paymentId);
        $outcome = null;

        DB::transaction(function () use ($pre, $charge, &$outcome) {
            // ลำดับล็อกเดียวกับ BookingService::release: ขา → รอบเรือ (เรียง id) → การจอง → แถวชำระเงิน
            $legs = BookingLeg::where('booking_id', $pre->booking_id)->orderBy('trip_id')->lockForUpdate()->get();
            Trip::whereIn('id', $legs->pluck('trip_id'))->orderBy('id')->lockForUpdate()->get();
            $booking = Booking::whereKey($pre->booking_id)->lockForUpdate()->firstOrFail();
            $p = OnlinePayment::whereKey($pre->id)->lockForUpdate()->firstOrFail();

            $outcome = $this->decide($p, $booking, $charge);
        }, 3);

        $p = OnlinePayment::findOrFail($paymentId);
        $this->notify($p, $outcome);

        return $p;
    }

    /** @return array{0:string,1:?string} [เหตุการณ์ใหม่: confirmed|refund|none, เหตุผลคืนเงิน] */
    private function decide(OnlinePayment $p, Booking $booking, Charge $charge): array
    {
        $p->forceFill([
            'gateway_status' => $charge->status, 'failure_code' => $charge->failureCode, 'last_synced_at' => now(),
        ]);

        // สถานะสุดท้ายแล้ว (ยืนยัน/ต้องคืนเงิน/คืนแล้ว): ไม่ทำซ้ำ
        if (in_array($p->status, ['verified', 'refund_required', 'refunded'], true)) {
            $p->save();

            return ['none', null];
        }

        if (! $charge->isSuccessful()) {
            if ($charge->isDead()) {
                $p->status = $charge->status === 'expired' ? 'expired' : 'failed';
            } elseif ($p->status === 'creating') {
                $p->status = 'pending';
            }
            $p->save();

            return ['none', null];
        }

        // ----- จ่ายสำเร็จจริง (Omise บอกเอง): ตรวจว่าตรงกับการจองในฐานข้อมูลทุกข้อ -----
        $p->paid_at ??= now();
        $matches = $charge->id === $p->charge_id
            && $charge->amount === (int) $p->amount_satang
            && (int) $p->amount_satang === (int) $booking->total_amount * 100
            && $charge->currency === 'THB' && $p->currency === 'THB'
            && (string) ($charge->metadata['booking_id'] ?? '') === (string) $booking->id
            && (string) ($charge->metadata['payment_id'] ?? '') === (string) $p->id;
        if (! $matches) {
            return $this->refund($p, 'mismatch');
        }

        if ($booking->booking_status === 'confirmed') {
            return $this->refund($p, 'duplicate');
        }
        if ($booking->booking_status === 'cancelled') {
            return $this->refund($p, 'cancelled'); // ห้ามฟื้นการจองที่ถูกยกเลิก
        }

        // เรือออกไปแล้ว (ขาใดเลยเวลาออก = เลยเวลาตัดรับจองที่ระบบจองใช้ คือ takeSeats ต้อง departs_at > now): ไม่ยืนยัน ต้องคืนเงิน
        if (Trip::whereIn('id', BookingLeg::where('booking_id', $booking->id)->pluck('trip_id'))->where('departs_at', '<=', now())->exists()) {
            return $this->refund($p, 'departed');
        }

        if ($booking->booking_status === 'expired') {
            // ฟื้นได้เฉพาะที่หมดเวลาเอง และที่นั่งยังว่างครบทุกขา (ธุรกรรมย่อยย้อนคืนที่นั่งถ้าไม่ครบ)
            try {
                $this->bookings->retakeSeatsForPaidBooking($booking);
            } catch (BookingException) {
                return $this->refund($p, 'no_seats');
            }
        } elseif ($booking->booking_status !== 'pending') {
            return $this->refund($p, 'not_open');
        }

        $booking->update([
            'booking_status' => 'confirmed', 'payment_status' => 'verified', 'confirmed_at' => now(),
            'expires_at' => null, 'seats_released_at' => null,
        ]);
        // สลิปที่ค้างรอตรวจ = ลูกค้าอาจโอนเงินจริงแล้วด้วย ห้ามปิดเป็น "ตรวจแล้ว" เงียบๆ: ทำเครื่องหมายโอนซ้ำ ให้แอดมินตรวจ/คืนเงิน
        Payment::where('booking_id', $booking->id)->where('status', 'submitted')->update([
            'status' => 'duplicate_transfer',
            'review_note' => 'ลูกค้าชำระออนไลน์สำเร็จแล้ว แต่มีสลิปโอนเงินด้วย ตรวจว่าเงินโอนเข้าบัญชีจริงไหม แล้วคืนเงินส่วนที่โอนซ้ำ',
        ]);
        $p->forceFill(['status' => 'verified', 'confirmed_at' => now()])->save();

        return ['confirmed', null];
    }

    private function refund(OnlinePayment $p, string $reason): array
    {
        $p->forceFill(['status' => 'refund_required', 'refund_reason' => $reason, 'refund_required_at' => now()])->save();

        return ['refund', $reason];
    }

    /** อีเมลส่งหลัง commit เท่านั้น (ล้มก็ไม่กระทบ: BookingService::sendMail จดหมายเหตุให้แอดมินเห็นเอง) */
    private function notify(OnlinePayment $p, array $outcome): void
    {
        [$event, $reason] = $outcome;
        if ($event === 'none') {
            return;
        }
        $booking = Booking::findOrFail($p->booking_id);
        if ($event === 'confirmed') {
            $this->bookings->sendMail($booking, BookingConfirmedMail::class, 'อีเมลยืนยันการจอง', true);
        } else {
            Log::warning("ต้องคืนเงิน: การจอง {$booking->reference} ({$reason}) online_payment #{$p->id}");
            $this->bookings->sendMail($booking, PaymentRefundMail::class, 'อีเมลแจ้งคืนเงิน', $reason, intdiv($p->amount_satang, 100));
        }
    }
}
