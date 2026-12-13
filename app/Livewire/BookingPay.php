<?php

namespace App\Livewire;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\OnlinePayment;
use App\Payments\GatewayException;
use App\Payments\Methods;
use App\Payments\OmiseConfig;
use App\Payments\PaymentGateway;
use App\Services\BookingService;
use App\Services\OnlinePaymentService;
use App\Services\PaymentConfirmer;
use App\Support\ContactInfo;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** หน้าเลือกวิธีจ่ายและรอผลของการจองที่มีอยู่แล้ว (เข้าด้วยโทเคนสุ่มของการจอง) ยอดมาจากฐานข้อมูลเสมอ ไม่รับยอดจากเบราว์เซอร์ */
class BookingPay extends Component
{
    #[Locked]
    public string $token = '';

    public ?string $error = null;
    public ?string $info = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->booking();
    }

    private function booking(): Booking
    {
        return Booking::with(['onlinePayments', 'legs.trip.route.origin', 'legs.trip.route.destination'])->where('access_token', $this->token)->firstOrFail();
    }

    /** เลือกวิธีจ่าย → สร้าง charge ฝั่งเซิร์ฟเวอร์ (ใบเดิมที่ยังใช้ได้จะถูกใช้ต่อ ไม่สร้างซ้ำ) */
    public function choose(string $method)
    {
        $this->error = $this->info = null;
        $key = 'pay-start:'.$this->token;
        if (RateLimiter::tooManyAttempts($key, 8)) {
            $this->error = 'กดบ่อยเกินไป กรุณารอสักครู่แล้วลองใหม่';

            return null;
        }
        RateLimiter::hit($key, 60);

        try {
            $payment = app(OnlinePaymentService::class)->start($this->booking(), $method);
        } catch (BookingException $e) {
            $this->error = $e->getMessage();

            return null;
        }

        return Methods::kind($payment->method) === 'redirect' ? $this->goToBank($payment->id) : null;
    }

    /** พาไปหน้าอนุมัติของธนาคาร (authorize_uri ดึงสดจาก Omise ไม่เก็บไว้) */
    public function goToBank(?int $paymentId = null)
    {
        $this->error = $this->info = null;
        if (! $this->allowOmiseCall('bank', 20)) {
            $this->error = 'กดบ่อยเกินไป กรุณารอสักครู่แล้วลองใหม่';

            return null;
        }
        $payment = $this->booking()->onlinePayments
            ->first(fn (OnlinePayment $p) => $p->status === 'pending' && Methods::kind($p->method) === 'redirect' && ($paymentId === null || $p->id === $paymentId));
        if (! $payment) {
            return null;
        }
        try {
            $charge = app(PaymentGateway::class)->retrieveCharge($payment->charge_id);
        } catch (GatewayException $e) {
            $this->error = $e->public;

            return null;
        }
        if (! $charge->authorizeUri || ! str_starts_with($charge->authorizeUri, 'https://') || $charge->status !== 'pending') {
            app(PaymentConfirmer::class)->sync($payment);
            $this->error = 'รายการชำระเงินนี้ใช้ต่อไม่ได้แล้ว กรุณาเลือกวิธีชำระเงินอีกครั้ง';

            return null;
        }

        return $this->redirect($charge->authorizeUri);
    }

    /**
     * ขีดจำกัดการเรียก Omise จากหน้านี้ (ทุกทางที่ไปถึง Omise ต้องผ่านที่นี่): ต่อโทเคนการจอง/ช่องทาง และรวมต่อ IP
     * เมธอด public ของ Livewire เรียกตรงจากเบราว์เซอร์ได้ จึงห้ามมีพารามิเตอร์ที่ข้ามขีดจำกัดได้
     */
    private function allowOmiseCall(string $bucket, int $perMinute): bool
    {
        $keys = ["pay-{$bucket}:".$this->token => $perMinute, 'pay-omise-ip:'.request()->ip() => 3 * $perMinute];
        foreach ($keys as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return false;
            }
        }
        foreach (array_keys($keys) as $key) {
            RateLimiter::hit($key, 60);
        }

        return true;
    }

    /** ถาม Omise เฉพาะรายการที่ยังรอผล (สถานะจบแล้วไม่ถามอีก) $force = ข้ามการเว้น 2 วินาที (ปุ่มตรวจสอบเท่านั้น ซึ่งผ่านขีดจำกัดแล้ว) */
    private function syncOpenPayments(bool $force): void
    {
        foreach ($this->booking()->onlinePayments as $p) {
            if ($p->isOpen() && $p->charge_id && ($force || ! $p->last_synced_at || $p->last_synced_at->lt(now()->subSeconds(2)))) {
                app(PaymentConfirmer::class)->sync($p);
            }
        }
    }

    /** poll อัตโนมัติ (ไม่มีพารามิเตอร์ ใช้การเว้น 2 วินาทีและขีดจำกัดเสมอ ไม่ว่าจะถูกเรียกด้วยอาร์กิวเมนต์อะไร) เกินขีดจำกัดก็แค่ข้ามเงียบๆ */
    public function refresh(): void
    {
        $this->error = $this->info = null;
        if ($this->allowOmiseCall('poll', 20)) {
            $this->syncOpenPayments(false);
        }
    }

    /** ปุ่ม "ตรวจสอบสถานะ": ไม่เกิน 20 ครั้ง/นาที ต่อการจอง */
    public function check(): void
    {
        $this->error = $this->info = null;
        if (! $this->allowOmiseCall('check', 20)) {
            $this->error = 'ตรวจสอบบ่อยเกินไป กรุณารอสักครู่';

            return;
        }
        $this->syncOpenPayments(true);
        $this->info = 'ตรวจสอบสถานะล่าสุดแล้ว';
    }

    public function render()
    {
        app(BookingService::class)->expireDueThrottled();
        $booking = $this->booking();
        $payments = $booking->onlinePayments;

        return view('livewire.booking-pay', [
            'booking' => $booking,
            'methods' => Methods::enabled(),
            'testMode' => OmiseConfig::isTestMode(),
            'active' => $payments->first(fn (OnlinePayment $p) => $p->status === 'pending'),
            'refund' => $payments->first(fn (OnlinePayment $p) => in_array($p->status, ['refund_required', 'refunded'], true)),
            'last' => $payments->first(fn (OnlinePayment $p) => in_array($p->status, ['failed', 'expired'], true)),
            'bank' => ContactInfo::bank(), // บัญชีรับโอนของการ์ด "โอนเงินแล้วแนบสลิป" (แสดงผลอย่างเดียว)
        ])->layout('components.layouts.mobile', ['title' => 'ชำระเงิน — เรือไปเกาะ', 'wide' => true]); // wide: เปลือก responsive (มือถือหน้าตาเดิม) จัดหน้าอย่างเดียว
    }
}
