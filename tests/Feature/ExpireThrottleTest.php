<?php

use App\Livewire\BookingFlow;
use App\Livewire\Home;
use App\Livewire\Reserve\Wizard;
use App\Models\Booking;
use App\Models\Trip;
use App\Services\BookingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// ที่นั่งของการจองที่หมดเวลาต้องถูกคืนเมื่อเปิดหน้าแรก/Wizard โดยไม่ต้องรอ bookings:expire (จำกัด 1 ครั้ง/นาที)

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    Cache::flush();
    $this->trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();
});

function expiredBooking(Trip $trip, int $pax = 2): Booking
{
    $b = app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => $pax, 'contact_name' => 'หมดเวลา', 'contact_phone' => '0812345678',
        'contact_email' => 'e@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
    $b->update(['expires_at' => now()->subMinute()]);

    return $b;
}

it('เปิดหน้าแรกแล้วคืนที่นั่งของการจองที่หมดเวลา โดยไม่เรียก bookings:expire', function () {
    $b = expiredBooking($this->trip);
    expect($this->trip->fresh()->seats_taken)->toBe(2);

    Livewire::test(Home::class);

    expect($this->trip->fresh()->seats_taken)->toBe(0)
        ->and($b->fresh()->booking_status)->toBe('expired')->and($b->fresh()->seats_released_at)->not->toBeNull();
});

it('เปิด Wizard แล้วคืนที่นั่ง', function () {
    $b = expiredBooking($this->trip);

    Livewire::test(Wizard::class);

    expect($this->trip->fresh()->seats_taken)->toBe(0)->and($b->fresh()->booking_status)->toBe('expired');
});

it('เปิดฟอร์ม /book เก่าแล้วคืนที่นั่ง', function () {
    $b = expiredBooking($this->trip);
    $route = $this->trip->route;

    Livewire::test(BookingFlow::class, ['origin' => $route->origin_port_id, 'dest' => $route->destination_port_id, 'date' => $this->trip->departs_at->toDateString(), 'pax' => 1]);

    expect($b->fresh()->booking_status)->toBe('expired');
});

it('เรียกซ้ำภายใน 1 นาทีไม่รันซ้ำ และหลังเกิน 1 นาทีรันอีก', function () {
    $first = expiredBooking($this->trip, 1);
    Livewire::test(Home::class);
    expect($first->fresh()->booking_status)->toBe('expired');

    $second = expiredBooking($this->trip, 1);
    Livewire::test(Home::class);
    Livewire::test(Wizard::class);
    expect($second->fresh()->booking_status)->toBe('pending')->and($this->trip->fresh()->seats_taken)->toBe(1); // ยังอยู่ในช่วง 1 นาที

    $this->travel(59)->seconds();
    Livewire::test(Home::class);
    expect($second->fresh()->booking_status)->toBe('pending');

    $this->travel(2)->seconds(); // เกิน 60 วินาทีนับจากรอบแรก
    Livewire::test(Home::class);
    expect($second->fresh()->booking_status)->toBe('expired')->and($this->trip->fresh()->seats_taken)->toBe(0);
});

it('ช่วงที่ถูกจำกัดความถี่ไม่ยิง query การจองเพิ่ม (เบา)', function () {
    $svc = app(BookingService::class);
    $svc->expireDueThrottled();

    $queries = [];
    DB::listen(function ($q) use (&$queries) { $queries[] = $q->sql; });
    $svc->expireDueThrottled();
    $svc->expireDueThrottled();

    expect(collect($queries)->filter(fn ($s) => str_contains($s, 'bookings')))->toBeEmpty();
});

it('ไม่มีอะไรหมดเวลา: รันครั้งเดียวด้วย query เดียว และไม่แตะที่นั่ง', function () {
    $b = app(BookingService::class)->create([
        'outbound_trip_id' => $this->trip->id, 'passengers' => 2, 'contact_name' => 'ยังไม่หมดเวลา', 'contact_phone' => '0812345678',
        'contact_email' => 'n@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
    $queries = [];
    DB::listen(function ($q) use (&$queries) { $queries[] = $q->sql; });

    expect(app(BookingService::class)->expireDueThrottled())->toBe(0);

    expect(collect($queries)->filter(fn ($s) => str_contains($s, 'from `bookings`') || str_contains($s, 'from "bookings"')))->toHaveCount(1)
        ->and($this->trip->fresh()->seats_taken)->toBe(2)->and($b->fresh()->booking_status)->toBe('pending');
});

it('คืนซ้ำสองครั้ง (throttled แล้ว expire ตรงๆ / cron) ไม่คืนที่นั่งซ้ำ', function () {
    $other = app(BookingService::class)->create([
        'outbound_trip_id' => $this->trip->id, 'passengers' => 3, 'contact_name' => 'ยังอยู่', 'contact_phone' => '0812345678',
        'contact_email' => 'k@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
    $b = expiredBooking($this->trip, 2); // สร้างทีหลัง เพราะ create() เรียก expireDue เองก่อนเสมอ

    expect(app(BookingService::class)->expireDueThrottled())->toBe(1)
        ->and(app(BookingService::class)->expireDue())->toBe(0)
        ->and(app(BookingService::class)->release($b->fresh(), 'expired'))->toBeFalse();
    $this->artisan('bookings:expire')->assertSuccessful();

    expect($this->trip->fresh()->seats_taken)->toBe(3)->and($other->fresh()->booking_status)->toBe('pending');
});

it('cache ใช้ไม่ได้ ต้องไม่ทำให้หน้าแรกพัง', function () {
    Cache::shouldReceive('add')->andThrow(new RuntimeException('cache down'));
    Illuminate\Support\Facades\Exceptions::fake();

    Livewire::test(Home::class)->assertOk();

    Illuminate\Support\Facades\Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'cache down');
});

it('การจองที่แนบสลิปแล้ว (submitted) หรือยืนยันแล้วไม่ถูกคืนที่นั่งตอนเปิดหน้า', function () {
    $b = expiredBooking($this->trip, 2);
    $b->update(['payment_status' => 'submitted']);

    Livewire::test(Home::class);

    expect($b->fresh()->booking_status)->toBe('pending')->and($this->trip->fresh()->seats_taken)->toBe(2);
});
