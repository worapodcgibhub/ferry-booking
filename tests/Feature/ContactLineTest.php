<?php

use App\Mail\BookingConfirmedMail;
use App\Mail\BookingReceivedMail;
use App\Models\Booking;
use App\Models\Trip;
use App\Services\BookingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/* กล่อง "ติดต่อสอบถาม" ทาง LINE (ขั้น 7A): ลิงก์มาจาก config (.env FERRY_LINE_URL) ไม่ตั้งค่า = ซ่อน */
const LINE_TEST_URL = 'https://line.me/ti/p/~line-for-tests';

beforeEach(function () {
    Storage::fake('public');
    Mail::fake();
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

function lineBooking(): Booking
{
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->orderBy('id')->firstOrFail();

    return app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 1, 'contact_name' => 'สมหญิง', 'contact_phone' => '0812345678',
        'contact_email' => 'line@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

function linePages(): array
{
    return [route('booking.show', lineBooking()->access_token), route('home'), route('booking.lookup')];
}

it('ตั้งค่า LINE แล้ว: หน้าสถานะ หน้าแรก และหน้าตรวจสอบการจองมีกล่องติดต่อสอบถามพร้อมลิงก์', function () {
    config(['ferry.line_url' => LINE_TEST_URL]);

    foreach (linePages() as $url) {
        $this->get($url)->assertOk()->assertSee('data-contact-line', false)->assertSee('ติดต่อสอบถาม')
            ->assertSee('href="'.LINE_TEST_URL.'"', false);
    }
});

it('ค่าว่างหรือไม่ใช่ลิงก์ https: ซ่อนกล่องทุกหน้าและในอีเมล', function (string $value) {
    config(['ferry.line_url' => $value]);

    foreach (linePages() as $url) {
        $this->get($url)->assertOk()->assertDontSee('data-contact-line', false)->assertDontSee('ติดต่อสอบถาม');
    }
    $b = lineBooking();
    foreach ([new BookingReceivedMail($b), new BookingConfirmedMail($b)] as $mail) {
        expect($mail->render())->not->toContain('ติดต่อสอบถาม')->not->toContain('line.me');
    }
})->with(['ว่าง' => [''], 'ช่องว่าง' => ['   '], 'javascript' => ['javascript:alert(1)'], 'ไม่ใช่ลิงก์' => ['@ferry']]);

it('ตั้งค่า LINE แล้ว: อีเมลรับคำขอและอีเมลยืนยันมีลิงก์ติดต่อสอบถาม', function () {
    config(['ferry.line_url' => LINE_TEST_URL]);
    $b = lineBooking();

    foreach ([new BookingReceivedMail($b), new BookingConfirmedMail($b)] as $mail) {
        expect($mail->render())->toContain('ติดต่อสอบถาม')->toContain('href="'.LINE_TEST_URL.'"');
    }
});

it('config อ่าน FERRY_LINE_URL จาก .env และค่าเริ่มต้นในโค้ดว่าง', function () {
    $key = 'FERRY_LINE_URL';
    $saved = $_ENV[$key] ?? $_SERVER[$key] ?? null;
    $set = function (?string $value) use ($key) {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        } else {
            putenv("{$key}={$value}");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
    };
    try {
        $set(null);
        expect((require config_path('ferry.php'))['line_url'])->toBe('');
        $set(' '.LINE_TEST_URL.' ');
        expect((require config_path('ferry.php'))['line_url'])->toBe(LINE_TEST_URL);
    } finally {
        $set($saved);
    }
});
