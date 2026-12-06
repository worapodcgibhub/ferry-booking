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
        return Booking::with('onlinePayments')->where('access_token', $this->token)->firstOrFail();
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

    /** ถาม Omise (ผ่าน PaymentConfirmer) ว่าจ่ายแล้วหรือยัง: ใช้กับ poll อัตโนมัติและปุ่ม "ตรวจสอบสถานะ" */
    public function refresh(bool $manual = false): void
    {
        $this->error = $this->info = null;
        foreach ($this->booking()->onlinePayments as $p) {
            if ($p->isOpen() && $p->charge_id && ($manual || ! $p->last_synced_at || $p->last_synced_at->lt(now()->subSeconds(2)))) {
                app(PaymentConfirmer::class)->sync($p);
            }
        }
    }

    public function check(): void
    {
        $key = 'pay-check:'.$this->token;
        if (RateLimiter::tooManyAttempts($key, 20)) {
            $this->error = 'ตรวจสอบบ่อยเกินไป กรุณารอสักครู่';

            return;
        }
        RateLimiter::hit($key, 60);
        $this->refresh(true);
        $this->info = 'ตรวจสอบสถานะล่าสุดแล้ว';
    }

    public function render()
    {
        app(BookingService::class)->expireDue();
        $booking = $this->booking();
        $payments = $booking->onlinePayments;

        return view('livewire.booking-pay', [
            'booking' => $booking,
            'methods' => Methods::enabled(),
            'testMode' => OmiseConfig::isTestMode(),
            'active' => $payments->first(fn (OnlinePayment $p) => $p->status === 'pending'),
            'refund' => $payments->first(fn (OnlinePayment $p) => in_array($p->status, ['refund_required', 'refunded'], true)),
            'last' => $payments->first(fn (OnlinePayment $p) => in_array($p->status, ['failed', 'expired'], true)),
        ])->layout('components.layouts.mobile', ['title' => 'ชำระเงิน — เรือไปเกาะ']);
    }
}
