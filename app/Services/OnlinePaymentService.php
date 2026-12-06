<?php

namespace App\Services;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\OnlinePayment;
use App\Payments\GatewayException;
use App\Payments\Methods;
use App\Payments\OmiseConfig;
use App\Payments\PaymentGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** เริ่มการชำระเงินออนไลน์ของการจองที่มีอยู่แล้ว (สร้าง charge ฝั่งเซิร์ฟเวอร์) ยอดมาจาก bookings.total_amount ในฐานข้อมูลเท่านั้น */
class OnlinePaymentService
{
    /** Omise: PromptPay ขั้นต่ำ 20 บาท (สตางค์) */
    public const MIN_SATANG = 2000;

    /** เหลือเวลาถือที่นั่งน้อยกว่านี้ (วินาที) ไม่เปิดการจ่ายใหม่ */
    public const MIN_HOLD_LEFT = 120;

    public function __construct(private PaymentGateway $gateway) {}

    /** @throws BookingException ข้อความไทยที่แสดงให้ลูกค้าได้ */
    public function start(Booking $booking, string $method): OnlinePayment
    {
        if (! isset(Methods::enabled()[$method])) {
            throw new BookingException('ช่องทางชำระเงินนี้ยังไม่เปิดให้ใช้งาน');
        }

        [$payment, $reused] = $this->reserveAttempt($booking, $method);
        if ($reused) {
            return $payment;
        }

        // เรียก Omise นอกธุรกรรม (ไม่ถือล็อกระหว่างรอเครือข่าย) แถว 'creating' กันการกดซ้ำพร้อมกันไว้แล้ว
        try {
            $holdEnd = $booking->fresh()->expires_at;
            $expiresAt = Methods::supportsExpiry($method)
                ? ($holdEnd->lt(now()->addDay()) ? $holdEnd : now()->addDay()) // อายุ QR ไม่เกินเวลาถือที่นั่ง และไม่เกิน 24 ชม.
                : null;
            $charge = $this->gateway->createCharge([
                'amount' => (int) $payment->amount_satang,
                'method' => $method,
                'ref_id' => $payment->ref_id,
                'return_uri' => Methods::kind($method) === 'redirect' ? route('payment.return', ['returnToken' => $payment->return_token]) : null,
                'expires_at' => $expiresAt,
                'metadata' => ['booking_id' => (string) $booking->id, 'reference' => $booking->reference, 'payment_id' => (string) $payment->id],
            ]);
        } catch (GatewayException $e) {
            $payment->update(['status' => 'failed', 'failure_code' => 'create_error']);
            Log::warning("สร้าง charge ไม่สำเร็จ online_payment #{$payment->id}: ".OmiseConfig::redact($e->getMessage()));
            throw new BookingException($e->public);
        }

        if ($charge->amount !== (int) $payment->amount_satang || $charge->currency !== 'THB') {
            // Omise ตอบยอดไม่ตรงกับที่ส่ง: ไม่ให้ลูกค้าจ่าย charge นี้ (ไม่แสดง QR/ไม่ redirect)
            $payment->update(['status' => 'failed', 'charge_id' => $charge->id, 'failure_code' => 'amount_mismatch']);
            Log::error("Omise ตอบยอด/สกุลเงินไม่ตรง online_payment #{$payment->id}");
            throw new BookingException('สร้างรายการชำระเงินไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        // บันทึกผลเฉพาะแถวที่ยังเป็น creating: ถ้าระหว่างรอ Omise แถวนี้ถูกตัดสินว่าล้มไปแล้ว (เกิน 30 วินาที แล้วมีคำขอใหม่) ห้ามเขียนทับกลับเป็น pending
        // ไม่งั้นจะมี charge จ่ายได้สองใบ ใบนี้ไม่แสดงให้ลูกค้า แต่เก็บเป็น abandoned ให้ระบบตรวจต่อ (ถ้าเผลอจ่ายจะยืนยัน/ทำเครื่องหมายคืนเงินตามปกติ)
        $saved = OnlinePayment::whereKey($payment->id)->where('status', 'creating')->update([
            'charge_id' => $charge->id, 'status' => 'pending', 'gateway_status' => $charge->status,
            'expires_at' => $charge->expiresAt ?? $expiresAt,
        ]);
        if ($saved !== 1) {
            OnlinePayment::whereKey($payment->id)->update([
                'charge_id' => $charge->id, 'status' => 'abandoned', 'gateway_status' => $charge->status, 'failure_code' => null,
                'expires_at' => $charge->expiresAt ?? $expiresAt,
            ]);
            throw new BookingException('ระบบกำลังสร้างรายการชำระเงินใหม่ กรุณารอสักครู่แล้วกดชำระเงินอีกครั้ง');
        }

        return $payment->fresh();
    }

    /**
     * ล็อกการจอง ตรวจว่าจ่ายได้ จัดการ charge ที่ค้างอยู่ แล้วสร้างแถวความพยายามใหม่ (status creating)
     *
     * @return array{0:OnlinePayment,1:bool} [แถว, ใช้ของเดิมต่อ]
     */
    private function reserveAttempt(Booking $booking, string $method): array
    {
        return DB::transaction(function () use ($booking, $method) {
            $b = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($b->booking_status !== 'pending' || ! in_array($b->payment_status, ['unpaid', 'rejected'], true) || ! $b->expires_at?->isFuture()) {
                throw new BookingException('การจองนี้ชำระออนไลน์ไม่ได้แล้ว (หมดเวลา ยกเลิก ยืนยันแล้ว หรือแจ้งโอนสลิปแล้ว)');
            }
            if ($b->expires_at->lt(now()->addSeconds(self::MIN_HOLD_LEFT))) {
                throw new BookingException('เหลือเวลาถือที่นั่งน้อยเกินไปสำหรับการชำระออนไลน์ กรุณาจองใหม่');
            }
            $amount = (int) $b->total_amount * 100;
            if ($amount < self::MIN_SATANG) {
                throw new BookingException('ยอดต่ำกว่าขั้นต่ำของการชำระออนไลน์ กรุณาติดต่อทีมงาน');
            }

            // นโยบาย: ต่อ 1 การจองมี charge ที่ "ใช้งานอยู่" ได้ไม่เกิน 1 ใบ (กดจ่ายซ้ำ/หลายแท็บไม่ทำให้เกิดหลาย charge)
            foreach (OnlinePayment::where('booking_id', $b->id)->whereIn('status', ['creating', 'pending'])->orderBy('id')->lockForUpdate()->get() as $old) {
                if ($old->status === 'creating') {
                    if ($old->created_at->gt(now()->subSeconds(30))) {
                        throw new BookingException('กำลังสร้างรายการชำระเงินอยู่ กรุณารอสักครู่แล้วลองใหม่');
                    }
                    $old->update(['status' => 'failed', 'failure_code' => 'create_timeout']); // ค้างนานเกินไป ถือว่าล้ม
                } elseif ($old->method === $method && ($old->expires_at === null || $old->expires_at->isFuture())) {
                    return [$old, true]; // วิธีเดียวกัน ยังไม่หมดอายุ ใช้ใบเดิมต่อ (ไม่สร้างซ้ำ)
                } else {
                    // เปลี่ยนวิธี/ใบเดิมหมดอายุ: เลิกใช้ใบเดิมฝั่งเรา แต่ยังถูก sync ต่อ ถ้าลูกค้าเผลอจ่ายใบเก่าสำเร็จจะถูกจัดการ (ยืนยัน หรือทำเครื่องหมายต้องคืนเงิน)
                    $old->update(['status' => 'abandoned']);
                }
            }

            $payment = OnlinePayment::create([
                'booking_id' => $b->id, 'method' => $method, 'amount_satang' => $amount, 'currency' => 'THB', 'status' => 'creating',
                'ref_id' => 'ferry-'.Str::lower(Str::random(26)),
                'return_token' => Str::random(40),
            ]);

            return [$payment, false];
        });
    }

    /** แอดมินบันทึกว่าคืนเงินแล้ว (คืนจริงทำเองใน Omise Dashboard) เก็บเวลา ผู้บันทึก และหมายเหตุ/เลขอ้างอิง */
    public function markRefunded(OnlinePayment $payment, \App\Models\User $by, string $note): void
    {
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > 500) {
            throw new BookingException('กรุณาระบุเลขอ้างอิงหรือหมายเหตุการคืนเงิน (ไม่เกิน 500 ตัวอักษร)');
        }
        DB::transaction(function () use ($payment, $by, $note) {
            $done = OnlinePayment::whereKey($payment->id)->where('status', 'refund_required')
                ->update(['status' => 'refunded', 'refunded_at' => now(), 'refunded_by' => $by->id, 'refund_note' => $note]);
            if ($done !== 1) {
                throw new BookingException('รายการนี้ไม่อยู่ในสถานะต้องคืนเงิน (อาจบันทึกไปแล้ว)');
            }
        });
    }
}
