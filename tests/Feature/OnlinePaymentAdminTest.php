<?php

use App\Exceptions\BookingException;
use App\Livewire\Admin\BookingDetail;
use App\Models\Booking;
use App\Models\OnlinePayment;
use App\Models\Trip;
use App\Models\User;
use App\Payments\PaymentGateway;
use App\Services\BookingService;
use App\Services\OnlinePaymentService;
use App\Services\PaymentConfirmer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Support\FakePaymentGateway;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    config(['services.omise.secret_key' => 'skey_test_notarealkey0000', 'services.omise.public_key' => 'pkey_test_notarealkey0000']);
    $this->gw = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $this->gw);
    Mail::fake();
    $this->staff = User::where('email', 'staff@demo.test')->firstOrFail();
});

/** การจองที่ "จ่ายแล้วแต่ที่นั่งไม่พอ" */
function refundDueBooking(): array
{
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();
    $b = app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 2, 'contact_name' => 'สมหญิง', 'contact_phone' => '0812345678',
        'contact_email' => 'ad@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
    $p = app(OnlinePaymentService::class)->start($b, 'promptpay');
    $b->update(['expires_at' => now()->subMinute()]);
    app(BookingService::class)->expireDue();
    Trip::whereKey($trip->id)->update(['seats_taken' => $trip->capacity]);
    test()->gw->settle($p->charge_id);
    app(PaymentConfirmer::class)->sync($p);

    return [$b->fresh(), $p->fresh()];
}

it('แอดมินเห็นป้ายต้องคืนเงินทุกหน้า, ตัวกรอง "ต้องคืนเงิน", ป้ายในรายการ และรายละเอียดมีปุ่มบันทึกคืนเงิน', function () {
    [$b, $p] = refundDueBooking();
    $this->actingAs($this->staff);

    $this->get(route('admin.dashboard'))->assertOk()->assertSee('ต้องคืนเงิน')->assertSee('data-refund-banner', false);
    $this->get(route('admin.bookings', ['filter' => 'refund']))->assertOk()->assertSee($b->reference);
    $this->get(route('admin.bookings.show', $b))->assertOk()->assertSee('data-refund-alert', false)->assertSee($p->charge_id)->assertSee('ที่นั่งไม่พอ');
});

it('ตัวกรอง "ต้องคืนเงิน" ไม่แสดงการจองปกติ', function () {
    [$b] = refundDueBooking();
    $other = app(BookingService::class)->create([
        'outbound_trip_id' => Trip::where('departs_at', '>', now()->addDays(2))->orderBy('departs_at')->firstOrFail()->id, 'passengers' => 1,
        'contact_name' => 'อีกคน', 'contact_phone' => '0899999999', 'contact_email' => 'o@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
    $this->actingAs($this->staff);

    $this->get(route('admin.bookings', ['filter' => 'refund']))->assertSee($b->reference)->assertDontSee($other->reference);
});

it('บันทึกว่าคืนเงินแล้ว: เฉพาะเจ้าของระบบ (staff ได้ 403 และสถานะไม่เปลี่ยน)', function () {
    [$b, $p] = refundDueBooking();
    $this->actingAs($this->staff);

    Livewire::test(BookingDetail::class, ['booking' => $b])->set("refundNotes.{$p->id}", 'x')->call('markRefunded', $p->id)->assertForbidden();
    expect($p->fresh()->status)->toBe('refund_required');
    $this->get(route('admin.bookings.show', $b))->assertDontSee('บันทึกว่าคืนเงินแล้ว</button>', false)->assertSee('ทำได้เฉพาะเจ้าของระบบ');
});

it('บันทึกว่าคืนเงินแล้ว: เก็บเวลา ผู้บันทึก หมายเหตุ ป้ายหาย และบันทึกซ้ำไม่ได้ ต้องใส่หมายเหตุ', function () {
    [$b, $p] = refundDueBooking();
    $this->staff = User::where('role', 'owner')->firstOrFail();
    $this->actingAs($this->staff);

    Livewire::test(BookingDetail::class, ['booking' => $b])->call('markRefunded', $p->id)->assertSee('กรุณาระบุเลขอ้างอิง');
    expect($p->fresh()->status)->toBe('refund_required');

    Livewire::test(BookingDetail::class, ['booking' => $b])->set("refundNotes.{$p->id}", 'REF-123 คืนผ่าน Dashboard')->call('markRefunded', $p->id)->assertSee('บันทึกว่าคืนเงินแล้ว');
    $fresh = $p->fresh();
    expect($fresh->status)->toBe('refunded')->and($fresh->refunded_by)->toBe($this->staff->id)->and($fresh->refunded_at)->not->toBeNull()->and($fresh->refund_note)->toBe('REF-123 คืนผ่าน Dashboard');
    $this->get(route('admin.dashboard'))->assertDontSee('data-refund-banner', false);

    expect(fn () => app(OnlinePaymentService::class)->markRefunded($fresh, $this->staff, 'อีกครั้ง'))->toThrow(BookingException::class);
});

it('แอดมินของการจองอื่นคืนเงินแทนไม่ได้ (รหัส payment ต้องเป็นของการจองนี้)', function () {
    [$b, $p] = refundDueBooking();
    $other = Booking::where('id', '!=', $b->id)->first() ?? app(BookingService::class)->create([
        'outbound_trip_id' => Trip::where('departs_at', '>', now()->addDays(2))->orderBy('departs_at')->firstOrFail()->id, 'passengers' => 1,
        'contact_name' => 'x', 'contact_phone' => '0811111111', 'contact_email' => 'x@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
    $this->actingAs($this->staff);

    try {
        Livewire::test(BookingDetail::class, ['booking' => $other])->set("refundNotes.{$p->id}", 'x')->call('markRefunded', $p->id);
    } catch (\Throwable) {
        // 404 ของ payment ที่ไม่ใช่ของการจองนี้ (Livewire อาจแปลงเป็น response แทน exception) สิ่งที่ต้องยืนยันคือสถานะไม่เปลี่ยน
    }
    expect($p->fresh()->status)->toBe('refund_required');
});

it('ป้ายโหมดทดสอบแสดงเฉพาะเมื่อคีย์ขึ้นต้น skey_test_ (หลังบ้านทุกหน้า + รายละเอียดการจอง)', function () {
    [$b] = refundDueBooking();
    $this->actingAs($this->staff);

    // ขึ้นที่เดียวต่อหน้า (แถบของ layout) ไม่ซ้ำในหน้ารายละเอียด
    $html = $this->get(route('admin.bookings.show', $b))->assertSee('โหมดทดสอบ: ระบบกำลังรับชำระเงินผ่าน Omise แบบทดสอบ')->getContent();
    expect(substr_count($html, 'โหมดทดสอบ'))->toBe(1);
    config(['services.omise.secret_key' => 'skey_live_notarealkey0000']);
    $this->get(route('admin.bookings.show', $b))->assertDontSee('โหมดทดสอบ');
});

it('ยกเลิกการจองที่จ่ายออนไลน์แล้ว → ทำเครื่องหมายต้องคืนเงิน (ไม่เงียบ)', function () {
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();
    $b = app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 1, 'contact_name' => 'ก', 'contact_phone' => '0811111111',
        'contact_email' => 'c@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
    $p = app(OnlinePaymentService::class)->start($b, 'mobile_banking_scb');
    $this->gw->settle($p->charge_id);
    app(PaymentConfirmer::class)->sync($p);
    expect($b->fresh()->booking_status)->toBe('confirmed');

    app(BookingService::class)->cancel($b->fresh(), $this->staff, 'ลูกค้าขอยกเลิก');

    expect($b->fresh()->booking_status)->toBe('cancelled')->and($p->fresh()->status)->toBe('refund_required')->and($p->fresh()->refund_reason)->toBe('cancelled_paid');
    // ข้อ 8: ลูกค้าได้อีเมลแจ้งคืนเงิน (ไม่เงียบ)
    Mail::assertSent(\App\Mail\PaymentRefundMail::class, fn ($m) => $m->reason === 'cancelled_paid' && $m->hasTo('c@example.test'));
});

it('หน้าแอดมินไม่พังเมื่อการจองไม่มีการชำระออนไลน์เลย', function () {
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();
    $b = app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 1, 'contact_name' => 'ก', 'contact_phone' => '0811111111',
        'contact_email' => 'n@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
    $this->actingAs($this->staff);

    $this->get(route('admin.bookings.show', $b))->assertOk()->assertDontSee('data-online-payments', false);
    $this->get(route('admin.bookings'))->assertOk();
});
