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

// ---------- ข้อ 3: payments:reconcile ----------

/** แถว pending เก่าของการจองอื่นที่ Omise ยังไม่ปิด (เช่น mobile banking ที่ไม่มีวันหมดอายุชัด) */
function hStuckRows(object $t, int $n, ?Carbon $syncedAt, ?Carbon $createdAt = null): array
{
    $other = hBooking(null, 1);
    $ids = [];
    for ($i = 0; $i < $n; $i++) {
        $c = $t->gw->createCharge(['amount' => 100, 'method' => 'mobile_banking_scb', 'ref_id' => 'x'.$i, 'return_uri' => null, 'expires_at' => null, 'metadata' => []]);
        $ids[] = OnlinePayment::create(['booking_id' => $other->id, 'method' => 'mobile_banking_scb', 'charge_id' => $c->id,
            'ref_id' => 'old'.bin2hex(random_bytes(6)), 'return_token' => bin2hex(random_bytes(8)), 'amount_satang' => 100, 'currency' => 'THB',
            'status' => 'pending', 'last_synced_at' => $syncedAt, 'created_at' => $createdAt ?? now()->subHour()])->id;
    }

    return $ids;
}

it('ข้อ 3: แถวค้างเก่า 100+ แถวไม่ทำให้รายการใหม่ที่จ่ายแล้วอดตาย (ไม่มีเพดาน 100 แถวตายตัว)', function () {
    hStuckRows($this, 130, null); // แถวค้างเก่ามาก่อน (id น้อยกว่า)
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'mobile_banking_scb');
    $this->gw->settle($p->charge_id);

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($b->fresh()->booking_status)->toBe('confirmed');
});

it('ข้อ 3: จำกัดต่อรอบ → ตรวจยังไม่เคยตรวจ/ตรวจนานสุดก่อน และหมุนเวียนจนครบทุกแถว (ไม่ใช่เก่าสุดก่อน)', function () {
    $old = hStuckRows($this, 12, now()->subMinutes(5)); // เพิ่งตรวจเมื่อ 5 นาทีก่อน
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'mobile_banking_scb'); // แถวใหม่ ยังไม่เคยตรวจ id มากสุด
    $this->gw->settle($p->charge_id);

    $this->artisan('payments:reconcile', ['--limit' => 5])->assertSuccessful();
    expect($b->fresh()->booking_status)->toBe('confirmed'); // แถวใหม่ถูกตรวจในรอบแรก ทั้งที่ id มากสุดและมีแถวค้างเก่ากว่า 12 แถว

    // รอบต่อๆ ไปหมุนเวียนไปแถวที่ตรวจนานสุด: 3 รอบ × 5 แถวครอบ 12 แถวค้างครบ
    foreach ([1, 2, 3] as $_) {
        $this->artisan('payments:reconcile', ['--limit' => 5])->assertSuccessful();
    }
    $threshold = now()->subMinutes(1);
    expect(OnlinePayment::whereIn('id', $old)->where('last_synced_at', '<', $threshold)->count())->toBe(0);
});

it('ข้อ 3: แถวเดียวพัง (exception ที่ไม่ใช่ GatewayException) ไม่หยุดทั้งรอบ', function () {
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'mobile_banking_scb');
    $other = hBooking(null, 1);
    $good = app(OnlinePaymentService::class)->start($other, 'promptpay');
    $gw = new class extends FakePaymentGateway {
        public string $badId = '';
        public function retrieveCharge(string $chargeId): \App\Payments\Charge
        {
            if ($chargeId === $this->badId) {
                throw new \RuntimeException('boom');
            }

            return parent::retrieveCharge($chargeId);
        }
    };
    $gw->charges = $this->gw->charges;
    $gw->badId = $p->charge_id;
    $gw->settle($good->charge_id);
    $this->app->instance(PaymentGateway::class, $gw);
    $this->withoutExceptionHandling([\RuntimeException::class]);

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($other->fresh()->booking_status)->toBe('confirmed');
});

it('ข้อ 3: รายการเก่าเกิน 3 วัน → ตรวจครั้งสุดท้ายแล้วปิด ไม่ตรวจอีก (และถ้าจ่ายแล้วจริงก็ยืนยัน)', function () {
    $stuck = hStuckRows($this, 2, now()->subDay(), now()->subDays(4));
    $this->artisan('payments:reconcile')->assertSuccessful();
    expect(OnlinePayment::whereIn('id', $stuck)->pluck('status')->unique()->all())->toBe(['expired']);

    $before = $this->gw->retrieves;
    $this->artisan('payments:reconcile')->assertSuccessful();
    expect($this->gw->retrieves - $before)->toBe(0); // ปิดแล้วไม่ถามอีก

    // เก่าเกิน 3 วันแต่จ่ายแล้วจริง: ตรวจครั้งสุดท้ายแล้วยืนยัน
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'mobile_banking_scb');
    OnlinePayment::whereKey($p->id)->update(['created_at' => now()->subDays(4)]);
    $this->gw->settle($p->charge_id);
    $this->artisan('payments:reconcile')->assertSuccessful();
    expect($b->fresh()->booking_status)->toBe('confirmed');
});

it('ข้อ 3: schedule ของ payments:reconcile มี withoutOverlapping', function () {
    $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'payments:reconcile'));
    expect($event)->not->toBeNull()->and($event->withoutOverlapping)->toBeTrue();
});

// ---------- ข้อ 5/7: charge ซ้ำจากแถว creating ที่ถูกตัดสินว่าล้ม / return token อายุสั้น ----------

it('ข้อ 5: แถว creating ที่ถูกตัดสินว่าล้ม (เกิน 30 วิ) แล้วคำขอเดิมเสร็จทีหลัง → ไม่เขียนทับเป็น pending (charge ที่จ่ายได้เหลือใบเดียว)', function () {
    $b = hBooking();
    $gw = new class extends FakePaymentGateway {
        public $hook = null;
        public function createCharge(array $request): \App\Payments\Charge
        {
            if ($h = $this->hook) {
                $this->hook = null;
                $h();
            }

            return parent::createCharge($request);
        }
    };
    $this->app->instance(PaymentGateway::class, $gw);
    $gw->hook = function () use ($b) {
        Carbon::setTestNow(now()->addSeconds(31)); // คำขอแรกช้า
        app(OnlinePaymentService::class)->start($b->fresh(), 'mobile_banking_scb'); // แท็บที่สองกดระหว่างนั้น
    };

    expect(fn () => app(OnlinePaymentService::class)->start($b, 'promptpay'))->toThrow(\App\Exceptions\BookingException::class);
    Carbon::setTestNow();

    expect(OnlinePayment::where('booking_id', $b->id)->where('status', 'pending')->count())->toBe(1)
        ->and(OnlinePayment::where('booking_id', $b->id)->where('status', 'abandoned')->count())->toBe(1); // ใบช้าถูกเก็บไว้ตรวจต่อ
});

it('ข้อ 7: return token ใช้ได้ภายใน 24 ชม. แต่หลังจากนั้นไม่ redirect ไปหน้าจองเต็ม (ขึ้นหน้ากลางๆ)', function () {
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'mobile_banking_scb');
    $this->gw->settle($p->charge_id);

    $this->get('/pay/return/'.$p->return_token)->assertRedirect(route('booking.pay', $b->access_token));

    Carbon::setTestNow(now()->addHours(25));
    $before = $this->gw->retrieves;
    $this->get('/pay/return/'.$p->return_token)->assertOk()->assertSee('ตรวจสถานะการจองจากอีเมล')->assertDontSee($b->access_token)
        ->assertHeader('Cache-Control');
    expect($this->gw->retrieves)->toBe($before);
});

// ---------- ข้อ 11: webhook secret บน production ----------

it('ข้อ 11: production ไม่ตั้ง OMISE_WEBHOOK_SECRET → webhook ตอบ 400 ไม่ถาม Omise; ตั้งแล้ว/ไม่ใช่ production ทำงานตามเดิม', function () {
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'promptpay');
    $this->gw->settle($p->charge_id);
    $body = json_encode(['key' => 'charge.complete', 'data' => ['object' => 'charge', 'id' => $p->charge_id]]);
    $post = fn () => $this->call('POST', '/webhooks/omise', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);

    $env = app()['env'];
    app()['env'] = 'production';
    $before = $this->gw->retrieves;
    $post()->assertStatus(400);
    expect($this->gw->retrieves)->toBe($before);

    app()['env'] = $env;
    $post()->assertOk();
});

// ---------- หน้าตา (ขั้น 10.1) ----------

it('หน้าจ่ายเงิน: มีสรุปเส้นทาง/วัน/เวลาทุกขา, 3 การ์ดเรียง แอปธนาคาร → PromptPay → โอน+สลิป, ปุ่มบันทึกภาพ QR เมื่อมี QR', function () {
    $out = Trip::where('departs_at', '>', now()->addDays(2))->orderBy('departs_at')->firstOrFail();
    $ret = Trip::where('route_id', '!=', $out->route_id)->where('departs_at', '>', $out->arrives_at)->orderBy('departs_at')->first();
    $b = app(BookingService::class)->create(['outbound_trip_id' => $out->id, 'return_trip_id' => $ret?->id, 'passengers' => 2, 'contact_name' => 'ก', 'contact_phone' => '0812345678',
        'contact_email' => 'ui@example.test', 'idempotency_key' => bin2hex(random_bytes(8))]);

    $html = $this->get(route('booking.pay', $b->access_token))->assertOk()->assertSee('ค่าโดยสารเรือ')->assertSee($out->route->label)
        ->assertSee($out->departs_at->format('H:i').' น.')->assertSee('ชำระผ่านแอปธนาคาร')->assertSee('PromptPay สแกน QR')->assertSee('โอนเงินแล้วแนบสลิป')->assertDontSee('data-save-qr', false)->getContent();
    expect(strpos($html, 'data-group="bank"'))->toBeLessThan(strpos($html, 'data-group="promptpay"'))
        ->and(strpos($html, 'data-group="promptpay"'))->toBeLessThan(strpos($html, 'data-group="transfer"'));
    if ($ret) {
        expect($b->legs)->toHaveCount(2);
        $this->get(route('booking.pay', $b->access_token))->assertSee($ret->route->label);
    }

    app(OnlinePaymentService::class)->start($b, 'promptpay');
    $this->get(route('booking.pay', $b->access_token))->assertSee('data-save-qr', false)->assertSee('บันทึกภาพ QR')->assertSee('ใช้โทรศัพท์เครื่องนี้ชำระ');
});

it('หน้าสำเร็จ: อีเมลตัดบรรทัดหลัง @ (มี <wbr> ไม่ใช่ break-all) และ escape ปลอดภัย', function () {
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'mobile_banking_scb');
    $this->gw->settle($p->charge_id);
    app(PaymentConfirmer::class)->sync($p);

    $this->get(route('booking.pay', $b->access_token))->assertSee('h@<wbr>example.test', false)->assertDontSee('break-all', false);
    expect((string) email_wbr('<b>x@y.z'))->toBe('&lt;b&gt;x@<wbr>y.z');
});

it('แอดมิน: จ่ายออนไลน์แล้ว ไม่ขึ้น "ลูกค้ายังไม่แจ้งโอน" (ขึ้น "ชำระออนไลน์" แทน) และไม่มีป้ายโหมดทดสอบซ้ำในหน้า', function () {
    $b = hBooking();
    $p = app(OnlinePaymentService::class)->start($b, 'promptpay');
    $this->gw->settle($p->charge_id);
    app(PaymentConfirmer::class)->sync($p);
    $this->actingAs(hStaff());

    $html = $this->get(route('admin.bookings.show', $b))->assertOk()->assertDontSee('ลูกค้ายังไม่แจ้งโอน')->assertSee('ชำระออนไลน์ (PromptPay QR)')->getContent();
    expect(substr_count($html, 'data-test-mode'))->toBe(1);

    // การจองที่ยังไม่จ่ายเลยยังขึ้นข้อความเดิม
    $this->get(route('admin.bookings.show', hBooking(null, 1)))->assertSee('ลูกค้ายังไม่แจ้งโอน');
});

it('ข้อ 9: duplicate → อีเมลและหน้าสถานะบอกว่าการจองยืนยันแล้ว รายการชำระซ้ำจะได้รับเงินคืน (ไม่ขึ้น "ยืนยันไม่ได้")', function () {
    $b = hBooking();
    $p1 = app(OnlinePaymentService::class)->start($b, 'promptpay');
    $p2 = app(OnlinePaymentService::class)->start($b, 'mobile_banking_scb');
    $this->gw->settle($p1->charge_id);
    $this->gw->settle($p2->charge_id);
    app(PaymentConfirmer::class)->sync($p1);
    app(PaymentConfirmer::class)->sync($p2);

    $this->get(route('booking.show', $b->access_token))->assertSee('การจองยืนยันแล้ว รายการชำระซ้ำ')->assertDontSee('แต่ยืนยันการจองนี้ไม่ได้');
    Mail::assertSent(PaymentRefundMail::class, function ($m) {
        $html = $m->render();

        return $m->reason === 'duplicate' && str_contains($html, 'การจองยืนยันแล้ว') && ! str_contains($html, 'แต่ยืนยันการจองนี้ไม่ได้') && str_contains($m->envelope()->subject, 'การจองยืนยันแล้ว');
    });
});
