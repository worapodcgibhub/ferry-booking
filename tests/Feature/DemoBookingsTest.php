<?php

use App\Models\Booking;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\Route;
use App\Models\Trip;
use App\Models\User;
use App\Services\BookingService;
use App\Services\DemoCatalog;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;

// ferry:demo-bookings: ชุดตัวอย่างผ่านตรรกะจริง รันซ้ำได้ --remove ลบเฉพาะตัวอย่าง --reset ล้างการจองทั้งหมดโดยไม่แตะผู้ใช้/เส้นทาง/รอบเรือ

beforeEach(function () {
    Carbon::setTestNow('2026-12-07 10:00:00');
    Storage::fake('local');
    Storage::fake('public');
    $this->seed(DatabaseSeeder::class);
    app(DemoCatalog::class)->install(Carbon::create(2026, 12, 8), 6);
    $this->tripA = fn () => Trip::where('departs_at', '2026-12-09 11:00:00')->whereHas('route.origin', fn ($q) => $q->where('name', DemoCatalog::MAINLAND_PORT))->whereHas('route.island', fn ($q) => $q->where('slug', 'koh-kood'))->firstOrFail();
    $this->tripOther = fn () => Trip::where('departs_at', '2026-12-12 14:00:00')->whereHas('route.origin', fn ($q) => $q->where('name', DemoCatalog::MAINLAND_PORT))->whereHas('route.island', fn ($q) => $q->where('slug', 'koh-kood'))->firstOrFail();
    $this->tripB = fn () => Trip::where('departs_at', '2026-12-10 11:00:00')->whereHas('route.origin', fn ($q) => $q->where('name', DemoCatalog::MAINLAND_PORT))->whereHas('route.island', fn ($q) => $q->where('slug', 'koh-kood'))->firstOrFail();
});

afterEach(fn () => Carbon::setTestNow());

it('สร้าง 10 รายการตัวอย่าง: รอบ 9 ธ.ค. เหลือ 2 ที่ รอบ 10 ธ.ค. เต็ม และที่นั่งตรงกับการจองจริง', function () {
    $this->artisan('ferry:demo-bookings')->assertSuccessful();

    expect(Booking::count())->toBe(10)
        ->and(($this->tripA)()->seats_left)->toBe(2)
        ->and(($this->tripB)()->seats_left)->toBe(0)
        ->and(Booking::where('booking_status', 'confirmed')->count())->toBe(5)   // จ่ายแล้ว 4 (รวมเติมที่นั่ง) + โอนซ้ำ 1
        ->and(Booking::where('booking_status', 'pending')->where('payment_status', 'submitted')->count())->toBe(2) // รอตรวจสลิป
        ->and(Booking::where('booking_status', 'pending')->where('payment_status', 'unpaid')->count())->toBe(1)    // รอชำระ
        ->and(Booking::where('booking_status', 'cancelled')->count())->toBe(1)
        ->and(Booking::where('booking_status', 'expired')->count())->toBe(1)
        ->and(Payment::where('status', 'duplicate_transfer')->count())->toBe(1)
        ->and(OnlinePayment::count())->toBe(0);

    // ที่นั่งของทุกรอบเท่ากับผลรวมผู้โดยสารของการจองที่ยังถือที่นั่ง
    foreach (Trip::where('seats_taken', '>', 0)->get() as $t) {
        $held = (int) DB::table('booking_legs')->join('bookings', 'bookings.id', '=', 'booking_legs.booking_id')
            ->where('trip_id', $t->id)->whereIn('booking_status', ['pending', 'confirmed'])->whereNull('seats_released_at')->sum('booking_legs.passengers');
        expect($t->seats_taken)->toBe($held);
    }
});

it('ชื่อขึ้นต้น "ตัวอย่าง" อีเมล @example.invalid สลิปเป็นภาพปลอมที่เก็บในดิสก์ และตั้ง mailer เป็น array', function () {
    $this->artisan('ferry:demo-bookings')->assertSuccessful();

    Booking::all()->each(fn ($b) => expect($b->contact_name)->toStartWith('ตัวอย่าง')->and($b->contact_email)->toEndWith('@example.invalid'));
    $slips = Payment::all();
    expect($slips)->not->toBeEmpty();
    $slips->each(fn ($p) => Storage::disk('local')->assertExists($p->slip_path));
    expect(config('mail.default'))->toBe('array');
});

it('รันซ้ำได้: ไม่เพิ่มรายการและที่นั่งไม่เปลี่ยน', function () {
    $this->artisan('ferry:demo-bookings')->assertSuccessful();
    $this->artisan('ferry:demo-bookings')->assertSuccessful();

    expect(Booking::count())->toBe(10)->and(($this->tripA)()->seats_left)->toBe(2)->and(($this->tripB)()->seats_left)->toBe(0);
});

it('--remove ลบเฉพาะตัวอย่างและคืนที่นั่ง การจองจริงยังอยู่', function () {
    $real = app(BookingService::class)->create([
        'outbound_trip_id' => ($this->tripOther)()->id, 'passengers' => 3,
        'contact_name' => 'สมชาย จริงใจ', 'contact_phone' => '0812345678', 'contact_email' => 'real@example.com', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
    $this->artisan('ferry:demo-bookings')->assertSuccessful();

    $this->artisan('ferry:demo-bookings --remove')->assertSuccessful();

    expect(Booking::pluck('id')->all())->toBe([$real->id])
        ->and(($this->tripA)()->seats_taken)->toBe(0)->and(($this->tripB)()->seats_taken)->toBe(0)
        ->and(Trip::find($real->legs()->first()->trip_id)->seats_taken)->toBe(3)
        ->and(Storage::disk('local')->allFiles('slips'))->toBe([]);
});

it('--reset ต้องยืนยัน ล้างการจองทั้งหมด (รวมของลูกค้า) แต่ไม่ลบผู้ใช้ เส้นทาง รอบเรือ และใช้ได้บน production', function () {
    $this->app['env'] = 'production';
    $users = User::count();
    $routes = Route::count();
    $trips = Trip::count();
    app(BookingService::class)->create([
        'outbound_trip_id' => ($this->tripOther)()->id, 'passengers' => 2,
        'contact_name' => 'ลูกค้าลองจอง', 'contact_phone' => '0812345678', 'contact_email' => 'try@example.com', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);

    // ปฏิเสธการยืนยัน → ไม่เปลี่ยนอะไร
    $this->artisan('ferry:demo-bookings --reset')->expectsConfirmation('ยืนยันล้างการจองทั้งหมด?', 'no')->assertFailed();
    expect(Booking::where('contact_name', 'ลูกค้าลองจอง')->count())->toBe(1);

    $this->artisan('ferry:demo-bookings --reset')->expectsConfirmation('ยืนยันล้างการจองทั้งหมด?', 'yes')->assertSuccessful();

    expect(Booking::where('contact_name', 'ลูกค้าลองจอง')->count())->toBe(0)
        ->and(Booking::count())->toBe(10)
        ->and(User::count())->toBe($users)->and(Route::count())->toBe($routes)->and(Trip::count())->toBe($trips)
        ->and(($this->tripOther)()->seats_taken)->toBe(0)
        ->and(($this->tripA)()->seats_left)->toBe(2)->and(($this->tripB)()->seats_left)->toBe(0);
});

it('แถบ "เว็บทดลอง" ปิดเป็นค่าเริ่มต้น เปิดด้วย ferry.demo_banner บนหน้าแรก หน้าจอง หน้าสถานะ(layout เดียวกับหน้าชำระเงิน) และหน้าค้นหา', function () {
    $this->withoutVite();
    $this->artisan('ferry:demo-bookings')->assertSuccessful();
    $b = Booking::where('booking_status', 'pending')->where('payment_status', 'unpaid')->firstOrFail();
    $pages = ['/', reserveUrl(), route('booking.show', $b->access_token), route('booking.lookup')];

    foreach ($pages as $p) {
        $this->get($p)->assertOk()->assertDontSee('data-demo-banner', false);
    }

    config(['ferry.demo_banner' => true, 'services.omise.secret_key' => 'skey_test_notarealkey0000', 'services.omise.public_key' => 'pkey_test_notarealkey0000']);
    foreach ($pages as $p) {
        $this->get($p)->assertOk()->assertSee('data-demo-banner', false)->assertSee('เว็บทดลอง ไม่มีการเก็บเงินจริง');
    }
});
