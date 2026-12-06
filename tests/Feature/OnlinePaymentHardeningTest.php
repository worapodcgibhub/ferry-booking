<?php

use App\Livewire\BookingStatus;
use App\Mail\BookingConfirmedMail;
use App\Mail\PaymentRefundMail;
use App\Models\Booking;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\Trip;
use App\Models\User;
use App\Payments\PaymentGateway;
use App\Services\BookingService;
use App\Services\OnlinePaymentService;
use App\Services\PaymentConfirmer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Support\FakePaymentGateway;

// ขั้น 10.1: แก้ผลรีวิวอิสระขั้น 10 (เทสต์ทุกข้อพังก่อนแก้ ผ่านหลังแก้) ใช้ FakePaymentGateway เท่านั้น ไม่เรียก Omise จริง

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    config(['services.omise.secret_key' => 'skey_test_notarealkey0000', 'services.omise.public_key' => 'pkey_test_notarealkey0000', 'services.omise.webhook_secret' => '']);
    $this->gw = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $this->gw);
    Mail::fake();
});

afterEach(fn () => Carbon::setTestNow());

function hBooking(?Trip $trip = null, int $pax = 2): Booking
{
    $trip ??= Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();

    return app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => $pax, 'contact_name' => 'ทดสอบ', 'contact_phone' => '0812345678',
        'contact_email' => 'h@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

function hStaff(): User
{
    return User::where('email', 'staff@demo.test')->firstOrFail();
}

function hOwner(): User
{
    return User::where('role', 'owner')->firstOrFail();
}

/** ลูกค้าจ่ายออนไลน์แล้ว (ระบบยังไม่ sync) จึงโอน+แนบสลิปด้วย */
function hPaidOnlineAndSlip(object $t): array
{
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'promptpay');
    $t->gw->settle($p->charge_id);
    app(BookingService::class)->submitPayment($b->fresh(), $b->total_amount, now(), UploadedFile::fake()->image('slip.png'));

    return [$b, $p];
}

// ---------- ข้อ 1: โอน/สลิปซ้ำกับจ่ายออนไลน์ ----------

it('ข้อ 1: ยืนยันด้วยออนไลน์ + มีสลิปค้าง → สลิปไม่ถูกปิดเป็น "ตรวจแล้ว" แต่ถูกทำเครื่องหมายโอนซ้ำ ต้องตรวจ/คืนเงิน', function () {
    [$b, $p] = hPaidOnlineAndSlip($this);

    app(PaymentConfirmer::class)->sync($p);

    $slip = Payment::where('booking_id', $b->id)->first();
    expect($b->fresh()->booking_status)->toBe('confirmed')
        ->and($slip->status)->toBe('duplicate_transfer')
        ->and($slip->reviewed_by)->toBeNull();
    Mail::assertSent(BookingConfirmedMail::class, 1); // ยืนยันครั้งเดียว ไม่ส่งซ้ำ
});

it('ข้อ 1: แอดมินเห็นแถบเตือนโอนซ้ำ + ตัวกรอง "ต้องคืนเงิน" เจอการจองนี้ และกดบันทึกได้เฉพาะเจ้าของ', function () {
    [$b, $p] = hPaidOnlineAndSlip($this);
    app(PaymentConfirmer::class)->sync($p);

    $this->actingAs(hOwner());
    $this->get(route('admin.bookings.show', $b))->assertSee('data-transfer-alert', false)->assertSee('มีการโอนซ้ำ');
    Livewire::test(\App\Livewire\Admin\Bookings::class)->set('filter', 'refund')->assertSee($b->reference);

    $slip = Payment::where('booking_id', $b->id)->first();
    $this->actingAs(hStaff());
    Livewire::test(\App\Livewire\Admin\BookingDetail::class, ['booking' => $b->fresh()])
        ->set("transferNotes.{$slip->id}", 'คืนแล้ว')->call('markTransferHandled', $slip->id);
    expect($slip->fresh()->status)->toBe('duplicate_transfer'); // staff ทำไม่ได้

    $this->actingAs(hOwner());
    Livewire::test(\App\Livewire\Admin\BookingDetail::class, ['booking' => $b->fresh()])
        ->call('markTransferHandled', $slip->id)->assertSee('กรุณาระบุ'); // ต้องมีหมายเหตุ
    Livewire::test(\App\Livewire\Admin\BookingDetail::class, ['booking' => $b->fresh()])
        ->set("transferNotes.{$slip->id}", 'โอนคืน 14:00')->call('markTransferHandled', $slip->id);
    expect($slip->fresh()->status)->toBe('transfer_refunded')->and($slip->fresh()->reviewed_by)->toBe(hOwner()->id);
});

it('ข้อ 1: แอดมินยืนยันสลิป (confirm) ซ้ำหลังยืนยันออนไลน์แล้วไม่ได้ และไม่ส่งอีเมลยืนยันซ้ำ', function () {
    [$b, $p] = hPaidOnlineAndSlip($this);
    app(PaymentConfirmer::class)->sync($p);
    Mail::assertSent(BookingConfirmedMail::class, 1);

    expect(fn () => app(BookingService::class)->confirm($b->fresh(), hStaff()))->toThrow(\App\Exceptions\BookingException::class);
    Mail::assertSent(BookingConfirmedMail::class, 1);
});

it('ข้อ 1: ลูกค้าอยู่หน้าแนบสลิปหลังจ่ายออนไลน์สำเร็จ (ยังไม่ sync) → แจ้งว่าจ่ายสำเร็จแล้ว ไม่ต้องโอนอีก และไม่สร้างสลิป', function () {
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'promptpay');
    $this->gw->settle($p->charge_id);

    Livewire::test(BookingStatus::class, ['token' => $b->access_token])
        ->set('slip', UploadedFile::fake()->image('slip.png'))->set('amount', $b->total_amount)
        ->call('submitPayment')->assertSee('ไม่ต้องโอนเงินอีก');

    expect(Payment::count())->toBe(0)->and($b->fresh()->booking_status)->toBe('confirmed');
});

it('ข้อ 1: หน้าสถานะของการจองที่ยืนยันออนไลน์แล้วไม่มีฟอร์มแนบสลิป', function () {
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'promptpay');
    $this->gw->settle($p->charge_id);
    app(PaymentConfirmer::class)->sync($p);

    $this->get(route('booking.show', $b->access_token))->assertDontSee('ส่งสลิปแจ้งโอน');
});

// ---------- ข้อ 2: ยืนยันหลังเรือออก ----------

function hSoonTrip(int $minutes = 10): Trip
{
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();
    $trip->update(['departs_at' => now()->addMinutes($minutes), 'arrives_at' => now()->addMinutes($minutes + 60)]);

    return $trip->fresh();
}

it('ข้อ 2: จ่ายหลังเรือออก → ไม่ยืนยัน ทำเครื่องหมาย departed ต้องคืนเงิน ไม่ส่งอีเมลยืนยัน แต่ส่งอีเมลแจ้งว่าจะติดต่อกลับ', function () {
    $b = hBooking(hSoonTrip(10));
    $p = app(OnlinePaymentService::class)->start($b, 'mobile_banking_scb');
    $seats = Trip::find($b->legs->first()->trip_id)->seats_taken;

    Carbon::setTestNow(now()->addMinutes(30)); // เรือออกไปแล้ว 20 นาที
    $this->gw->settle($p->charge_id);
    app(PaymentConfirmer::class)->sync($p);

    expect($b->fresh()->booking_status)->not->toBe('confirmed')
        ->and($p->fresh()->status)->toBe('refund_required')->and($p->fresh()->refund_reason)->toBe('departed');
    Mail::assertNotSent(BookingConfirmedMail::class);
    Mail::assertSent(PaymentRefundMail::class, fn ($m) => $m->reason === 'departed');
});

it('ข้อ 2: ถือที่นั่ง = ต่ำสุดของ 60 นาที กับเวลาก่อนเรือออก', function () {
    $near = hBooking(hSoonTrip(25));
    expect($near->expires_at->diffInMinutes($near->created_at, true))->toBeLessThanOrEqual(25);
    expect($near->expires_at->lte($near->legs->first()->trip->departs_at))->toBeTrue();

    $far = hBooking(Trip::where('departs_at', '>', now()->addDays(3))->orderBy('departs_at')->firstOrFail());
    expect((int) round($far->created_at->diffInMinutes($far->expires_at, true)))->toBe(60);
});

it('ข้อ 2: ยืนยันปกติเมื่อเรือยังไม่ออก (control)', function () {
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'mobile_banking_scb');
    $this->gw->settle($p->charge_id);
    app(PaymentConfirmer::class)->sync($p);
    expect($b->fresh()->booking_status)->toBe('confirmed');
    Mail::assertSent(BookingConfirmedMail::class, 1);
});

// ---------- ข้อ 4: ขีดจำกัดการเรียก Omise จากหน้าจ่ายเงิน ----------

it('ข้อ 4: refresh() เรียกตรงด้วยอาร์กิวเมนต์ใดๆ (true/ปลอม) ข้ามขีดจำกัดไม่ได้ → Omise ถูกถามไม่เกิน 20 ครั้ง/นาที', function () {
    $b = hBooking();
    app(OnlinePaymentService::class)->start($b, 'promptpay');
    $c = Livewire::test(\App\Livewire\BookingPay::class, ['token' => $b->access_token]);
    $before = $this->gw->retrieves;
    for ($i = 0; $i < 60; $i++) {
        $c->call('refresh', true);
        $c->call('refresh', 'manual');
    }

    expect($this->gw->retrieves - $before)->toBeLessThanOrEqual(2); // เว้น 2 วินาทีเสมอ (ไม่ใช่ 60+)
});

it('ข้อ 4: ปุ่มตรวจสอบกด 60 ครั้ง → เรียก Omise ไม่เกิน 20 ครั้ง และขึ้นข้อความรอสักครู่', function () {
    $b = hBooking();
    app(OnlinePaymentService::class)->start($b, 'promptpay');
    $c = Livewire::test(\App\Livewire\BookingPay::class, ['token' => $b->access_token]);
    $before = $this->gw->retrieves;
    for ($i = 0; $i < 60; $i++) {
        $c->call('check');
    }

    expect($this->gw->retrieves - $before)->toBeLessThanOrEqual(20);
    $c->assertSee('ตรวจสอบบ่อยเกินไป');
});

it('ข้อ 4: goToBank เรียกตรงรัวๆ ก็ถูกจำกัด (ทางตรงอีกทางที่ไปถึง Omise)', function () {
    $b = hBooking();
    app(OnlinePaymentService::class)->start($b, 'mobile_banking_scb');
    $c = Livewire::test(\App\Livewire\BookingPay::class, ['token' => $b->access_token]);
    $before = $this->gw->retrieves;
    for ($i = 0; $i < 60; $i++) {
        $c->call('goToBank');
    }

    expect($this->gw->retrieves - $before)->toBeLessThanOrEqual(20);
});

it('ข้อ 4: จำกัดรวมต่อ IP ด้วย (หลายการจองจาก IP เดียวกัน ยิงรวมกันไม่เกิน 60/นาที)', function () {
    $tokens = [];
    foreach (range(1, 5) as $i) {
        $b = hBooking(null, 1);
        app(OnlinePaymentService::class)->start($b, 'promptpay');
        $tokens[] = $b->access_token;
    }
    $before = $this->gw->retrieves;
    foreach ($tokens as $t) {
        $c = Livewire::test(\App\Livewire\BookingPay::class, ['token' => $t]);
        for ($i = 0; $i < 20; $i++) {
            $c->call('check');
        }
    }

    expect($this->gw->retrieves - $before)->toBeLessThanOrEqual(60);
});

it('ข้อ 4: สถานะจบแล้ว (ยืนยันแล้ว) ไม่เรียก Omise อีกไม่ว่าจะกดอะไร', function () {
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'promptpay');
    $this->gw->settle($p->charge_id);
    app(PaymentConfirmer::class)->sync($p);
    $c = Livewire::test(\App\Livewire\BookingPay::class, ['token' => $b->access_token]);
    $before = $this->gw->retrieves;
    $c->call('check')->call('refresh')->call('goToBank');

    expect($this->gw->retrieves - $before)->toBe(0);
});
