<?php

namespace App\Livewire;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Services\BookingService;
use App\Services\PaymentConfirmer;
use App\Support\ContactInfo;
use Carbon\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class BookingStatus extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $token = '';

    public ?int $amount = null;
    public ?string $transferredAt = null;
    public $slip = null;
    public ?string $message = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $booking = $this->booking();
        $this->amount = $booking->total_amount;
        $this->transferredAt = now()->format('Y-m-d\TH:i');
    }

    /** เข้าถึงด้วยลิงก์เฉพาะรายการ (token ยาวสุ่ม) เท่านั้น เลขจองอย่างเดียวเปิดไม่ได้ */
    private function booking(): Booking
    {
        return Booking::with(['legs.trip.route.origin', 'legs.trip.route.destination', 'payments', 'onlinePayments'])
            ->where('access_token', $this->token)->firstOrFail();
    }

    public function submitPayment(): void
    {
        $booking = $this->booking();

        // ลูกค้าอาจจ่ายออนไลน์สำเร็จไปแล้วโดยระบบยังไม่ทันรู้: ถาม Omise ก่อน ถ้าจ่ายแล้วห้ามรับสลิป (กันโอนซ้ำ)
        if ($this->paidOnline($booking, sync: true)) {
            $this->reset('slip');
            $this->message = self::PAID_ONLINE_MESSAGE;

            return;
        }

        $this->validate([
            'amount' => 'required|integer|min:1',
            'transferredAt' => 'required|date|before_or_equal:now',
            'slip' => 'required|file|mimes:jpg,jpeg,png,pdf|max:'.config('ferry.slip_max_kb'),
        ], [
            'amount.required' => 'กรุณากรอกยอดที่โอน',
            'transferredAt.required' => 'กรุณาระบุวันและเวลาที่โอน',
            'transferredAt.before_or_equal' => 'เวลาที่โอนต้องไม่เป็นอนาคต',
            'slip.required' => 'กรุณาแนบสลิปการโอน',
            'slip.mimes' => 'ไฟล์สลิปต้องเป็น JPG, PNG หรือ PDF',
            'slip.max' => 'ไฟล์ใหญ่เกิน '.(config('ferry.slip_max_kb') / 1024).' MB — ลองถ่ายภาพหน้าจอสลิปแทน ไฟล์จะเล็กกว่า',
        ]);

        try {
            app(BookingService::class)->submitPayment($booking, (int) $this->amount, Carbon::parse($this->transferredAt), $this->slip);
        } catch (BookingException $e) {
            // ชนกับการยืนยันออนไลน์ที่เพิ่งเกิดขึ้นพอดี: บอกว่าจ่ายสำเร็จแล้วแทนข้อความทั่วไป
            $this->message = $this->paidOnline($this->booking()) ? self::PAID_ONLINE_MESSAGE : $e->getMessage();

            return;
        }

        $this->reset('slip');
        $this->message = null;
    }

    public const PAID_ONLINE_MESSAGE = 'ชำระเงินออนไลน์สำเร็จแล้ว การจองนี้ยืนยันแล้ว ไม่ต้องโอนเงินอีก และไม่ต้องส่งสลิป';

    private function paidOnline(Booking $booking, bool $sync = false): bool
    {
        if ($sync) {
            foreach ($booking->onlinePayments as $op) {
                if ($op->isOpen() && $op->charge_id) {
                    app(PaymentConfirmer::class)->sync($op);
                }
            }
            $booking = $this->booking();
        }

        return $booking->onlinePayments->contains(fn ($p) => $p->status === 'verified');
    }

    public function render()
    {
        app(BookingService::class)->expireDue();

        return view('livewire.booking-status', ['booking' => $this->booking(), 'bank' => ContactInfo::bank()])
            ->layout('components.layouts.mobile', ['title' => 'สถานะการจอง — เรือไปเกาะ', 'wide' => true, 'active' => 'lookup']); // wide: เปลือก responsive (มือถือหน้าตาเดิม) จัดหน้าอย่างเดียว
    }
}
