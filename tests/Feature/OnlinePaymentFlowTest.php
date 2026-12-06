<?php

use App\Exceptions\BookingException;
use App\Mail\BookingConfirmedMail;
use App\Mail\PaymentRefundMail;
use App\Models\Booking;
use App\Models\OnlinePayment;
use App\Models\Trip;
use App\Payments\GatewayException;
use App\Payments\PaymentGateway;
use App\Services\BookingService;
use App\Services\OnlinePaymentService;
use App\Services\PaymentConfirmer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakePaymentGateway;

// ชำระเงินออนไลน์: ทุกเทสต์ใช้ FakePaymentGateway (ไม่เรียก Omise จริง) และคีย์ปลอมที่ไม่ใช่คีย์จริง

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    config(['services.omise.secret_key' => 'skey_test_notarealkey0000', 'services.omise.public_key' => 'pkey_test_notarealkey0000']);
    $this->gw = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $this->gw);
    Mail::fake();
});

function onlineBooking(int $passengers = 2): Booking
{
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();

    return app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => $passengers, 'contact_name' => 'สมหญิง',
        'contact_phone' => '0812345678', 'contact_email' => 'op@example.test',
        'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

function startPay(Booking $b, string $method = 'promptpay'): OnlinePayment
{
    return app(OnlinePaymentService::class)->start($b, $method);
}

function seatsTaken(Booking $b): int
{
    return (int) $b->legs()->first()->trip()->value('seats_taken');
}

/** ทำให้การจองหมดเวลาถือที่นั่งเอง แล้วให้ระบบคืนที่นั่งตามปกติ */
function holdExpires(Booking $b): void
{
    $b->update(['expires_at' => now()->subMinute()]);
    app(BookingService::class)->expireDue();
}

it('สร้าง charge ด้วยยอดจากฐานข้อมูล (สตางค์/THB) พร้อม metadata และอายุ QR ไม่เกินเวลาถือที่นั่ง', function () {
    $b = onlineBooking();
    $p = startPay($b);

    $req = $this->gw->created[0];
    expect($req['amount'])->toBe($b->total_amount * 100)
        ->and($req['method'])->toBe('promptpay')
        ->and($req['metadata'])->toMatchArray(['booking_id' => (string) $b->id, 'payment_id' => (string) $p->id])
        ->and($req['expires_at']->getTimestamp())->toBeLessThanOrEqual($b->expires_at->getTimestamp())
        ->and($p->status)->toBe('pending')->and($p->amount_satang)->toBe($b->total_amount * 100)
        ->and($p->charge_id)->toBe($this->gw->lastId());
});

it('mobile banking: ส่ง return_uri ที่ใช้โทเคนสุ่มของความพยายามนั้น (ไม่มีโทเคนการจอง/เลขจอง/ข้อมูลส่วนตัว) และไม่ส่ง expires_at', function () {
    $b = onlineBooking();
    $p = startPay($b, 'mobile_banking_scb');

    $uri = $this->gw->created[0]['return_uri'];
    expect($uri)->toContain('/pay/return/'.$p->return_token)->and(strlen($p->return_token))->toBeGreaterThanOrEqual(32)
        ->and($uri)->not->toContain($b->access_token)->not->toContain($b->reference)->not->toContain($b->contact_phone)->not->toContain('example.test')
        ->and($this->gw->created[0]['expires_at'])->toBeNull();
});

it('จ่ายสำเร็จ → ยืนยันการจอง ส่งอีเมลหนึ่งฉบับ และยืนยันซ้ำกี่ครั้งก็ไม่เกิดผลซ้ำ', function () {
    $b = onlineBooking();
    $p = startPay($b);
    $before = seatsTaken($b);
    $this->gw->settle($p->charge_id);

    $confirmer = app(PaymentConfirmer::class);
    foreach (range(1, 4) as $_) {
        $confirmer->sync($p);
    }

    $b = $b->fresh();
    expect($b->booking_status)->toBe('confirmed')->and($b->payment_status)->toBe('verified')->and($b->expires_at)->toBeNull()
        ->and($p->fresh()->status)->toBe('verified')->and($p->fresh()->confirmed_at)->not->toBeNull()
        ->and(seatsTaken($b))->toBe($before);
    Mail::assertSent(BookingConfirmedMail::class, 1);
    // หลังเป็นสถานะสุดท้ายแล้วไม่ต้องถาม Omise อีก
    expect($this->gw->retrieves)->toBe(1);
});

it('ยังไม่จ่าย (pending) → ไม่ยืนยัน', function () {
    $b = onlineBooking();
    $p = startPay($b);
    app(PaymentConfirmer::class)->sync($p);

    expect($b->fresh()->booking_status)->toBe('pending')->and($p->fresh()->status)->toBe('pending');
    Mail::assertNotSent(BookingConfirmedMail::class);
});

it('charge ล้มเหลว/หมดอายุ: ไม่ยืนยัน การจองเดิมยังอยู่ และลองจ่ายใหม่หรือเปลี่ยนวิธีได้โดยไม่สร้างการจองซ้ำ', function () {
    $b = onlineBooking();
    $p1 = startPay($b);
    $this->gw->fail($p1->charge_id, 'insufficient_balance');
    app(PaymentConfirmer::class)->sync($p1);
    expect($p1->fresh()->status)->toBe('failed')->and($p1->fresh()->failure_code)->toBe('insufficient_balance')->and($b->fresh()->booking_status)->toBe('pending');

    $p2 = startPay($b, 'mobile_banking_scb');
    $this->gw->expire($p2->charge_id);
    app(PaymentConfirmer::class)->sync($p2);
    expect($p2->fresh()->status)->toBe('expired');

    $p3 = startPay($b);
    expect($p3->id)->not->toBe($p1->id)->and(Booking::count())->toBe(1)->and($p3->status)->toBe('pending');
    $this->gw->settle($p3->charge_id);
    app(PaymentConfirmer::class)->sync($p3);
    expect($b->fresh()->booking_status)->toBe('confirmed');
});

it('ยอด/สกุลเงิน/metadata ที่ Omise ตอบไม่ตรงกับการจอง → ไม่ยืนยัน ทำเครื่องหมายต้องคืนเงิน (mismatch)', function (array $changes) {
    $b = onlineBooking();
    $p = startPay($b);
    $this->gw->set($p->charge_id, ['status' => 'successful', 'paid' => true] + $changes);

    app(PaymentConfirmer::class)->sync($p);

    expect($b->fresh()->booking_status)->toBe('pending')
        ->and($p->fresh()->status)->toBe('refund_required')->and($p->fresh()->refund_reason)->toBe('mismatch');
    Mail::assertNotSent(BookingConfirmedMail::class);
})->with([
    'ยอดน้อยกว่า' => [['amount' => 100]],
    'ยอดมากกว่า' => [['amount' => 99999900]],
    'สกุลเงินอื่น' => [['currency' => 'USD']],
    'metadata การจองอื่น' => [['metadata' => ['booking_id' => '99999', 'payment_id' => '1']]],
    'metadata ไม่มี' => [['metadata' => []]],
]);

it('ยอดการจองในฐานข้อมูลเปลี่ยนหลังสร้าง charge → ไม่ยืนยันด้วยยอดเก่า', function () {
    $b = onlineBooking();
    $p = startPay($b);
    Booking::whereKey($b->id)->update(['total_amount' => $b->total_amount + 100]);
    $this->gw->settle($p->charge_id);

    app(PaymentConfirmer::class)->sync($p);

    expect($b->fresh()->booking_status)->toBe('pending')->and($p->fresh()->refund_reason)->toBe('mismatch');
});

it('จ่ายสำเร็จหลังหมดเวลาถือที่นั่งและที่นั่งยังว่าง → กันที่นั่งใหม่และยืนยัน', function () {
    $b = onlineBooking(2);
    $p = startPay($b);
    $after = seatsTaken($b);
    holdExpires($b);
    expect($b->fresh()->booking_status)->toBe('expired')->and(seatsTaken($b))->toBe($after - 2);

    $this->gw->settle($p->charge_id);
    app(PaymentConfirmer::class)->sync($p);

    $b = $b->fresh();
    expect($b->booking_status)->toBe('confirmed')->and($b->seats_released_at)->toBeNull()->and(seatsTaken($b))->toBe($after)
        ->and($p->fresh()->status)->toBe('verified');
    Mail::assertSent(BookingConfirmedMail::class, 1);
});

it('จ่ายสำเร็จหลังหมดเวลาและที่นั่งไม่พอ → ไม่ยืนยัน ไม่กันที่นั่ง ทำเครื่องหมายต้องคืนเงิน (no_seats) และแจ้งลูกค้า', function () {
    $b = onlineBooking(2);
    $p = startPay($b);
    holdExpires($b);
    $trip = $b->legs()->first()->trip;
    Trip::whereKey($trip->id)->update(['seats_taken' => $trip->capacity - 1]); // เหลือ 1 ที่ แต่ต้องการ 2
    $this->gw->settle($p->charge_id);

    app(PaymentConfirmer::class)->sync($p);

    expect($b->fresh()->booking_status)->toBe('expired')->and($trip->fresh()->seats_taken)->toBe($trip->capacity - 1)
        ->and($p->fresh()->status)->toBe('refund_required')->and($p->fresh()->refund_reason)->toBe('no_seats')->and($p->fresh()->refund_required_at)->not->toBeNull();
    Mail::assertSent(PaymentRefundMail::class, fn ($m) => $m->reason === 'no_seats' && $m->amount === $b->total_amount);
    Mail::assertNotSent(BookingConfirmedMail::class);
    // sync ซ้ำ: ไม่ส่งอีเมลซ้ำ
    app(PaymentConfirmer::class)->sync($p);
    Mail::assertSent(PaymentRefundMail::class, 1);
});

it('จ่ายสำเร็จหลังการจองถูกยกเลิก → ห้ามฟื้น ห้ามกันที่นั่ง ทำเครื่องหมายต้องคืนเงิน (cancelled)', function () {
    $b = onlineBooking(2);
    $p = startPay($b);
    app(BookingService::class)->cancel($b, \App\Models\User::first() ?? \App\Models\User::factory()->create(), 'ลูกค้าขอยกเลิก');
    $seats = seatsTaken($b);
    $this->gw->settle($p->charge_id);

    app(PaymentConfirmer::class)->sync($p);

    expect($b->fresh()->booking_status)->toBe('cancelled')->and(seatsTaken($b))->toBe($seats)
        ->and($p->fresh()->refund_reason)->toBe('cancelled')->and($p->fresh()->status)->toBe('refund_required');
});

it('จ่ายสองใบสำเร็จทั้งคู่ → ยืนยันด้วยใบแรก ใบที่สองต้องคืนเงิน (duplicate) ไม่ยืนยันซ้ำ', function () {
    $b = onlineBooking();
    $p1 = startPay($b);
    $p2 = startPay($b, 'mobile_banking_scb'); // เปลี่ยนวิธี: ใบแรกถูก abandoned ฝั่งเรา แต่ยังถูก sync
    expect($p1->fresh()->status)->toBe('abandoned');
    $this->gw->settle($p1->charge_id);
    $this->gw->settle($p2->charge_id);

    app(PaymentConfirmer::class)->sync($p1);
    app(PaymentConfirmer::class)->sync($p2);

    expect($p1->fresh()->status)->toBe('verified')->and($p2->fresh()->status)->toBe('refund_required')->and($p2->fresh()->refund_reason)->toBe('duplicate')
        ->and(seatsTaken($b))->toBe($b->passengers);
    Mail::assertSent(BookingConfirmedMail::class, 1);
});

it('กดจ่ายซ้ำด้วยวิธีเดิม → ใช้ charge ใบเดิม ไม่สร้างใหม่', function () {
    $b = onlineBooking();
    $a = startPay($b);
    $c = startPay($b);

    expect($c->id)->toBe($a->id)->and($this->gw->created)->toHaveCount(1)->and(OnlinePayment::count())->toBe(1);
});

it('เริ่มจ่ายไม่ได้เมื่อการจองหมดเวลา/ยกเลิก/ยืนยันแล้ว/แจ้งโอนสลิปแล้ว', function (callable $mutate) {
    $b = onlineBooking();
    $mutate($b);

    expect(fn () => startPay($b->fresh()))->toThrow(BookingException::class);
    expect($this->gw->created)->toBeEmpty();
})->with([
    'หมดเวลา' => [fn (Booking $b) => holdExpires($b)],
    'ยืนยันแล้ว' => [fn (Booking $b) => $b->update(['booking_status' => 'confirmed', 'payment_status' => 'verified'])],
    'แจ้งโอนสลิปแล้ว' => [fn (Booking $b) => $b->update(['payment_status' => 'submitted'])],
    'ยกเลิก' => [fn (Booking $b) => app(BookingService::class)->cancel($b, \App\Models\User::first() ?? \App\Models\User::factory()->create())],
]);

it('เหลือเวลาถือที่นั่งน้อยเกินไป → ไม่เปิดการจ่าย', function () {
    $b = onlineBooking();
    $b->update(['expires_at' => now()->addSeconds(60)]);

    expect(fn () => startPay($b->fresh()))->toThrow(BookingException::class, 'น้อยเกินไป');
});

it('Omise สร้าง charge ไม่ได้ → แจ้งข้อความไทยที่ไม่มีคีย์/รายละเอียด การจองไม่เสีย ลองใหม่ได้', function () {
    $b = onlineBooking();
    $this->gw->failCreate = new GatewayException('Omise HTTP 401 skey_test_notarealkey0000 bad', 'เชื่อมต่อระบบชำระเงินไม่ได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง');

    try {
        startPay($b);
        $this->fail('should throw');
    } catch (BookingException $e) {
        expect($e->getMessage())->not->toContain('skey_')->and($e->getMessage())->toContain('ลองใหม่');
    }
    expect(OnlinePayment::first()->status)->toBe('failed')->and($b->fresh()->booking_status)->toBe('pending');

    $this->gw->failCreate = null;
    expect(startPay($b)->status)->toBe('pending');
});

it('ข้อความ GatewayException ลบคีย์ออกเสมอ', function () {
    $e = new GatewayException('error with skey_test_notarealkey0000 and pkey_test_notarealkey0000');

    expect($e->getMessage())->not->toContain('notarealkey')->and($e->getMessage())->toContain('[redacted]');
});

it('ถาม Omise ไม่ได้ชั่วคราว (retrieve ล้ม) → ไม่เปลี่ยนสถานะอะไรเลย', function () {
    $b = onlineBooking();
    $p = startPay($b);
    $this->gw->settle($p->charge_id);
    $this->gw->failRetrieve = new GatewayException('timeout');

    app(PaymentConfirmer::class)->sync($p);
    expect($p->fresh()->status)->toBe('pending')->and($b->fresh()->booking_status)->toBe('pending');

    $this->gw->failRetrieve = null;
    app(PaymentConfirmer::class)->sync($p);
    expect($b->fresh()->booking_status)->toBe('confirmed');
});

it('การจองที่แนบสลิปรอตรวจอยู่แล้วจ่ายออนไลน์สำเร็จ → ยืนยัน แต่สลิปไม่ถูกปิดเป็น "ตรวจแล้ว" เงียบๆ: ทำเครื่องหมายโอนซ้ำ ต้องตรวจ/คืนเงิน (ข้อ 1 ขั้น 10.1)', function () {
    $b = onlineBooking();
    $p = startPay($b);
    $b->update(['payment_status' => 'submitted']);
    \App\Models\Payment::create(['booking_id' => $b->id, 'reported_amount' => $b->total_amount, 'transferred_at' => now(), 'slip_path' => 'x.png']);
    $this->gw->settle($p->charge_id);

    app(PaymentConfirmer::class)->sync($p);

    expect($b->fresh()->booking_status)->toBe('confirmed')->and(\App\Models\Payment::first()->status)->toBe('duplicate_transfer');
});
