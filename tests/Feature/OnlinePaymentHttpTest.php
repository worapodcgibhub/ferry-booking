<?php

use App\Livewire\BookingPay;
use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\OnlinePayment;
use App\Models\Trip;
use App\Payments\PaymentGateway;
use App\Services\BookingService;
use App\Services\OnlinePaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Support\FakePaymentGateway;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    config(['services.omise.secret_key' => 'skey_test_notarealkey0000', 'services.omise.public_key' => 'pkey_test_notarealkey0000', 'services.omise.webhook_secret' => '']);
    $this->gw = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $this->gw);
    Mail::fake();
    RateLimiter::clear('x');
});

function httpBooking(): Booking
{
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();

    return app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 2, 'contact_name' => 'สมหญิง', 'contact_phone' => '0812345678',
        'contact_email' => 'http@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

function signed(string $raw, string $secretB64, ?int $ts = null): array
{
    $ts ??= time();

    return [
        'Omise-Signature' => hash_hmac('sha256', $ts.'.'.$raw, base64_decode($secretB64, true)),
        'Omise-Signature-Timestamp' => (string) $ts,
    ];
}

function webhookBody(string $chargeId, array $over = []): string
{
    return json_encode($over + ['object' => 'event', 'key' => 'charge.complete', 'data' => ['object' => 'charge', 'id' => $chargeId, 'status' => 'successful', 'paid' => true, 'amount' => 1]]);
}

// ---------- webhook ----------

it('webhook charge.complete: ตอบ 200 แล้วไปถาม Omise เอง ยืนยันการจอง (ไม่เชื่อ status/amount ใน payload)', function () {
    $b = httpBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'promptpay');
    $this->gw->settle($p->charge_id);

    $this->call('POST', '/webhooks/omise', [], [], [], ['CONTENT_TYPE' => 'application/json'], webhookBody($p->charge_id))->assertOk();

    expect($b->fresh()->booking_status)->toBe('confirmed')->and($p->fresh()->status)->toBe('verified');
    Mail::assertSent(BookingConfirmedMail::class, 1);
});

it('webhook ปลอมที่บอกว่า successful แต่ Omise บอกว่ายัง pending → ไม่ยืนยัน', function () {
    $b = httpBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'promptpay');

    $this->call('POST', '/webhooks/omise', [], [], [], ['CONTENT_TYPE' => 'application/json'], webhookBody($p->charge_id))->assertOk();

    expect($b->fresh()->booking_status)->toBe('pending')->and($p->fresh()->status)->toBe('pending');
    expect($this->gw->retrieves)->toBe(1);
});

it('webhook ของ charge ที่ไม่มีในระบบ/payload แปลกๆ → 200 โดยไม่ถาม Omise และไม่ error', function (string $body) {
    $this->call('POST', '/webhooks/omise', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertOk();
    expect($this->gw->retrieves)->toBe(0);
})->with([
    'charge ไม่มี' => [fn () => webhookBody('chrg_test_unknown')] ,
    'ไม่ใช่ json' => ['not json'],
    'ว่าง' => [''],
    'id แปลก' => [fn () => webhookBody('../../etc/passwd')],
    'ไม่ใช่ charge' => [json_encode(['object' => 'event', 'data' => ['object' => 'customer', 'id' => 'cust_test_1']])],
]);

it('webhook: ไม่ต้องมี CSRF token', function () {
    $this->post('/webhooks/omise', ['x' => 1])->assertOk();
});

it('webhook: ตั้ง OMISE_WEBHOOK_SECRET แล้ว ลายเซ็นผิด/ไม่มี/หมดอายุ = 400 และไม่ยืนยันอะไร, ลายเซ็นถูก = ผ่าน', function () {
    $secret = base64_encode(random_bytes(32));
    config(['services.omise.webhook_secret' => $secret]);
    $b = httpBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'promptpay');
    $this->gw->settle($p->charge_id);
    $raw = webhookBody($p->charge_id);
    $server = fn (array $h) => collect($h)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all() + ['CONTENT_TYPE' => 'application/json'];

    $this->call('POST', '/webhooks/omise', [], [], [], ['CONTENT_TYPE' => 'application/json'], $raw)->assertStatus(400);
    $this->call('POST', '/webhooks/omise', [], [], [], $server(['Omise-Signature' => 'deadbeef', 'Omise-Signature-Timestamp' => (string) time()]), $raw)->assertStatus(400);
    $this->call('POST', '/webhooks/omise', [], [], [], $server(signed($raw, base64_encode(random_bytes(32)))), $raw)->assertStatus(400);
    $this->call('POST', '/webhooks/omise', [], [], [], $server(signed($raw, $secret, time() - 3600)), $raw)->assertStatus(400);
    $this->call('POST', '/webhooks/omise', [], [], [], $server(signed($raw.' ', $secret)), $raw)->assertStatus(400); // body ถูกแก้
    expect($p->fresh()->status)->toBe('pending')->and($this->gw->retrieves)->toBe(0);

    $this->call('POST', '/webhooks/omise', [], [], [], $server(signed($raw, $secret)), $raw)->assertOk();
    expect($b->fresh()->booking_status)->toBe('confirmed');
});

it('webhook: ลายเซ็นสองค่า (ช่วงหมุนเวียน secret) ผ่านถ้าตรงค่าใดค่าหนึ่ง', function () {
    $secret = base64_encode(random_bytes(32));
    config(['services.omise.webhook_secret' => $secret]);
    $raw = webhookBody('chrg_test_unknown');
    $h = signed($raw, $secret);
    $h['Omise-Signature'] = 'aaaa,'.$h['Omise-Signature'];

    $this->call('POST', '/webhooks/omise', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_OMISE_SIGNATURE' => $h['Omise-Signature'], 'HTTP_OMISE_SIGNATURE_TIMESTAMP' => $h['Omise-Signature-Timestamp']], $raw)->assertOk();
});

it('webhook มี rate limit', function () {
    for ($i = 0; $i < 120; $i++) {
        $this->post('/webhooks/omise')->assertOk();
    }
    $this->post('/webhooks/omise')->assertStatus(429);
});

// ---------- return page ----------

it('หน้า return: ไม่เชื่อ query string ถาม Omise เอง แล้วพาไปหน้าจ่ายเงิน และไม่มีข้อมูลส่วนตัวใน URL', function () {
    $b = httpBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'mobile_banking_scb');

    // query แกล้งบอกว่าสำเร็จ ขณะที่ Omise ยัง pending
    $r = $this->get('/pay/return/'.$p->return_token.'?status=successful&paid=true&charge='.$p->charge_id);
    $r->assertRedirect(route('booking.pay', $b->access_token));
    expect($b->fresh()->booking_status)->toBe('pending')->and($r->headers->get('Cache-Control'))->toContain('no-store');

    $this->gw->settle($p->charge_id);
    $this->get('/pay/return/'.$p->return_token)->assertRedirect();
    expect($b->fresh()->booking_status)->toBe('confirmed');
});

it('หน้า return: โทเคนมั่วหรือรูปแบบผิด = 404', function () {
    $this->get('/pay/return/'.str_repeat('a', 40))->assertNotFound();
    $this->get('/pay/return/short')->assertNotFound();
});

// ---------- QR proxy ----------

it('QR: ส่งเป็น image/svg+xml พร้อม nosniff/no-store/CSP sandbox เฉพาะ charge PromptPay ที่ยังรอจ่ายของการจองนั้น', function () {
    $b = httpBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'promptpay');
    $url = route('booking.pay.qr', ['token' => $b->access_token, 'payment' => $p->id]);

    $r = $this->get($url)->assertOk();
    expect($r->headers->get('Content-Type'))->toBe('image/svg+xml')
        ->and($r->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($r->headers->get('Cache-Control'))->toContain('no-store')
        ->and($r->headers->get('Content-Security-Policy'))->toContain('sandbox');

    // การจองอื่นขอ QR ของ payment นี้ไม่ได้
    $other = httpBooking();
    $this->get(route('booking.pay.qr', ['token' => $other->access_token, 'payment' => $p->id]))->assertNotFound();
    // mobile banking ไม่มี QR
    $m = app(OnlinePaymentService::class)->start($other, 'mobile_banking_scb');
    $this->get(route('booking.pay.qr', ['token' => $other->access_token, 'payment' => $m->id]))->assertNotFound();
    // จ่ายสำเร็จแล้ว ไม่แสดง QR อีก
    $this->gw->settle($p->charge_id);
    $this->get($url)->assertNotFound();
});

// ---------- หน้าจ่ายเงิน ----------

it('หน้าจ่ายเงิน: โทเคนผิด 404, ไม่แคช, มีป้ายโหมดทดสอบเมื่อคีย์เป็น skey_test_, แสดงยอดจากฐานข้อมูล', function () {
    $b = httpBooking();

    $this->get('/booking/'.str_repeat('z', 48).'/pay')->assertNotFound();
    $r = $this->get(route('booking.pay', $b->access_token))->assertOk()
        ->assertSee('โหมดทดสอบ ไม่มีการตัดเงินจริง')->assertSee(number_format($b->total_amount).' บาท')
        ->assertSee('PromptPay สแกน QR')->assertSee('แสดง QR')->assertSee('ไทยพาณิชย์')->assertSee('SCB Easy')->assertSee('โอนเงินแล้วแนบสลิป')->assertSee('แนบสลิป');
    expect($r->headers->get('Cache-Control'))->toContain('no-store');
});

it('หน้าจ่ายเงิน: คีย์ไม่ใช่โหมดทดสอบ → ไม่มีป้าย, ไม่มีคีย์ในหน้า', function () {
    config(['services.omise.secret_key' => 'skey_live_notarealkey0000']);
    $b = httpBooking();

    $this->get(route('booking.pay', $b->access_token))->assertOk()->assertDontSee('โหมดทดสอบ')->assertDontSee('notarealkey');
});

it('หน้าจ่ายเงิน: PromptPay แสดง QR ผ่าน <img> ของเรา (ไม่ใช่ URL ของ Omise) และไม่มี SVG ฝังในหน้า', function () {
    $b = httpBooking();

    $t = Livewire::test(BookingPay::class, ['token' => $b->access_token])->call('choose', 'promptpay');
    $t->assertSee('สแกน QR')->assertSeeHtml('/pay/'.OnlinePayment::first()->id.'/qr')->assertDontSeeHtml('<svg xmlns')->assertDontSeeHtml('api.omise.co');
});

it('หน้าจ่ายเงิน: mobile banking redirect ไป authorize_uri ที่ Omise ให้มา', function () {
    $b = httpBooking();

    Livewire::test(BookingPay::class, ['token' => $b->access_token])->call('choose', 'mobile_banking_scb')
        ->assertRedirect($this->gw->charges[$this->gw->lastId()]->authorizeUri);
});

it('หน้าจ่ายเงิน: polling เห็นจ่ายสำเร็จแล้วขึ้นข้อความยืนยัน (ไม่ต้องมี webhook)', function () {
    $b = httpBooking();
    $t = Livewire::test(BookingPay::class, ['token' => $b->access_token])->call('choose', 'promptpay');
    $this->gw->settle(OnlinePayment::first()->charge_id);

    $t->call('check')->assertSee('ชำระเงินสำเร็จ ยืนยันการจองแล้ว');
    expect($b->fresh()->booking_status)->toBe('confirmed');
});

it('หน้าจ่ายเงิน: จ่ายล้มเหลว → แจ้งเหตุผลและเลือกจ่ายใหม่ได้ ไม่สร้างการจองใหม่', function () {
    $b = httpBooking();
    $t = Livewire::test(BookingPay::class, ['token' => $b->access_token])->call('choose', 'promptpay');
    $this->gw->fail(OnlinePayment::first()->charge_id, 'payment_cancelled');

    $t->call('check')->assertSee('การชำระเงินถูกยกเลิก')->assertSee('ลองใหม่')->call('choose', 'promptpay')->assertSee('สแกน QR');
    expect(Booking::count())->toBe(1)->and(OnlinePayment::count())->toBe(2);
});

it('หน้าจ่ายเงิน: ยอดจากเบราว์เซอร์ไม่มีทางเข้า (property ล็อก/ไม่มีพารามิเตอร์ยอด) และวิธีที่ไม่รู้จักถูกปฏิเสธ', function () {
    $b = httpBooking();
    $t = Livewire::test(BookingPay::class, ['token' => $b->access_token])->call('choose', 'bitcoin');

    $t->assertSee('ยังไม่เปิดให้ใช้งาน');
    expect(OnlinePayment::count())->toBe(0);
    expect(fn () => Livewire::test(BookingPay::class, ['token' => $b->access_token])->set('token', 'x'))->toThrow(\Exception::class, 'locked property');
});

it('หน้าจ่ายเงิน: ได้รับเงินแล้วแต่ที่นั่งหมด แสดงข้อความต้องคืนเงินชัดเจน', function () {
    $b = httpBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'promptpay');
    $b->update(['expires_at' => now()->subMinute()]);
    app(BookingService::class)->expireDue();
    $trip = $b->legs()->first()->trip;
    Trip::whereKey($trip->id)->update(['seats_taken' => $trip->capacity]);
    $this->gw->settle($p->charge_id);

    $this->get('/pay/return/'.$p->return_token)->assertRedirect();
    $this->get(route('booking.pay', $b->access_token))->assertSee('ได้รับเงินแล้ว แต่ยืนยันการจองไม่ได้')->assertSee('ที่นั่งไม่พอ');
    $this->get(route('booking.show', $b->access_token))->assertSee('ได้รับเงิน')->assertSee('ทีมงานจะคืนเงินให้เต็มจำนวน');
});

// ---------- การเชื่อมกับ wizard/หน้าสถานะ ----------

it('ไม่ตั้งคีย์ Omise → ไม่มีปุ่มชำระออนไลน์ในหน้าสถานะ และเริ่มจ่ายออนไลน์ไม่ได้', function () {
    config(['services.omise.secret_key' => '']);
    $b = httpBooking();

    $this->get(route('booking.show', $b->access_token))->assertOk()->assertDontSee('ชำระเงินออนไลน์');
    expect(fn () => app(OnlinePaymentService::class)->start($b, 'promptpay'))->toThrow(\App\Exceptions\BookingException::class);
});

it('ตั้งคีย์แล้ว หน้าสถานะมีลิงก์ไปหน้าจ่ายเงิน และยังมีช่องโอน+สลิปเดิม', function () {
    $b = httpBooking();

    $this->get(route('booking.show', $b->access_token))->assertOk()->assertSee('ชำระเงินออนไลน์')->assertSee('แจ้งโอนและแนบสลิป');
});
