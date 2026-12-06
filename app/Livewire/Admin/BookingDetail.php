<?php

namespace App\Livewire\Admin;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Services\BookingService;
use Livewire\Attributes\Locked;
use Livewire\Component;

class BookingDetail extends Component
{
    #[Locked]
    public int $bookingId;

    // สองช่องแยกตัวแปรกัน: เหตุผลที่ยอดไม่ตรง (ลูกค้าเห็น) กับเหตุผลการยกเลิก (หมายเหตุภายใน)
    public string $evidenceReason = '';
    public string $cancelReason = '';
    public ?string $flash = null;
    public ?string $error = null;

    public function mount(Booking $booking): void
    {
        $this->bookingId = $booking->id;
    }

    private function booking(): Booking
    {
        return Booking::with(['legs.trip.route.origin', 'legs.trip.route.destination', 'payments.reviewer', 'onlinePayments.refunder'])->findOrFail($this->bookingId);
    }

    /** $clear = ชื่อช่องที่จะล้างเมื่อสำเร็จ (ล้างเฉพาะช่องของปุ่มที่กด ไม่ยุ่งกับอีกช่อง; ถ้าไม่สำเร็จคงข้อความไว้ให้แก้) */
    private function run(callable $fn, string $ok, ?string $clear = null): void
    {
        $this->error = $this->flash = null;
        try {
            // ถ้า $fn คืนข้อความมา ใช้ข้อความนั้นแทน $ok
            $message = $fn(app(BookingService::class), $this->booking());
            $this->flash = is_string($message) ? $message : $ok;
            if ($clear) {
                $this->{$clear} = '';
            }
        } catch (BookingException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function confirm(): void
    {
        $this->run(
            fn ($s, $b) => $s->confirm($b, auth()->user()) ? null : 'ยืนยันการจองแล้ว',
            'ยืนยันการจองแล้ว และส่งอีเมลยืนยันให้ลูกค้าแล้ว',
        );
    }

    public function requestEvidence(): void
    {
        $this->run(fn ($s, $b) => $s->requestNewEvidence($b, auth()->user(), $this->evidenceReason), 'บันทึกเหตุผลและขอหลักฐานใหม่จากลูกค้าแล้ว', 'evidenceReason');
    }

    /** @var array<int,string> หมายเหตุ/เลขอ้างอิงการคืนเงิน ต่อรหัส online_payments */
    public array $refundNotes = [];

    /** @var array<int,string> หมายเหตุการตรวจโอนซ้ำ ต่อรหัส payments (แยกจาก refundNotes กันรหัสชนกัน) */
    public array $transferNotes = [];

    public function markRefunded(int $onlinePaymentId): void
    {
        abort_unless(auth()->user()?->isOwner(), 403, 'เฉพาะเจ้าของระบบเท่านั้น');
        $this->error = $this->flash = null;
        try {
            $payment = \App\Models\OnlinePayment::where('booking_id', $this->bookingId)->findOrFail($onlinePaymentId);
            app(\App\Services\OnlinePaymentService::class)->markRefunded($payment, auth()->user(), (string) ($this->refundNotes[$onlinePaymentId] ?? ''));
            unset($this->refundNotes[$onlinePaymentId]);
            $this->flash = 'บันทึกว่าคืนเงินแล้ว';
        } catch (BookingException $e) {
            $this->error = $e->getMessage();
        }
    }

    /** เจ้าของบันทึกว่าตรวจเรื่องโอนซ้ำ (สลิปที่มากับการจ่ายออนไลน์) และคืนเงินแล้ว */
    public function markTransferHandled(int $paymentId): void
    {
        abort_unless(auth()->user()?->isOwner(), 403, 'เฉพาะเจ้าของระบบเท่านั้น');
        $this->error = $this->flash = null;
        $note = trim((string) ($this->transferNotes[$paymentId] ?? ''));
        if ($note === '' || mb_strlen($note) > 500) {
            $this->error = 'กรุณาระบุเลขอ้างอิงหรือหมายเหตุการตรวจ/คืนเงิน (ไม่เกิน 500 ตัวอักษร)';

            return;
        }
        $done = \App\Models\Payment::where('booking_id', $this->bookingId)->whereKey($paymentId)->where('status', 'duplicate_transfer')
            ->update(['status' => 'transfer_refunded', 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_note' => $note]);
        if ($done !== 1) {
            $this->error = 'รายการนี้ไม่อยู่ในสถานะโอนซ้ำที่ต้องตรวจ (อาจบันทึกไปแล้ว)';

            return;
        }
        unset($this->transferNotes[$paymentId]);
        $this->flash = 'บันทึกการตรวจ/คืนเงินโอนซ้ำแล้ว';
    }

    public function cancelBooking(): void
    {
        $this->run(fn ($s, $b) => $s->cancel($b, auth()->user(), trim($this->cancelReason) ?: null), 'ยกเลิกการจองและคืนที่นั่งแล้ว', 'cancelReason');
    }

    public function render()
    {
        $b = $this->booking();

        return view('livewire.admin.booking-detail', [
            'b' => $b,
            'line' => $b->booking_status === 'confirmed' ? app(BookingService::class)->lineMessage($b) : null,
        ])->layout('layouts::admin', ['title' => 'การจอง '.$b->reference]);
    }
}
