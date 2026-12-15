<?php

use App\Models\Trip;
use App\Services\BookingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;

// H2a: footer/เมนูไม่มี "ช่วยเหลือ" · แถว © | เจ้าหน้าที่ · ไม่มีลิงก์ตรวจสอบการจองและไม่มีเครดิตภาพปกใน footer

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('public');
    $this->seed(DatabaseSeeder::class);
});

it('หน้าแรกและหน้าตรวจสอบการจอง: ไม่มี #help / id="help" / คำว่า "ช่วยเหลือ" ในเมนูและ footer · footer ไม่มีลิงก์ตรวจสอบการจอง (เมนูบนมีอยู่แล้ว)', function (string $route) {
    $html = $this->get(route($route))->assertOk()->getContent();

    expect($html)->not->toContain('#help')->not->toContain('id="help"')->not->toContain('ช่วยเหลือ');
    $footer = substr($html, strpos($html, '<footer'));
    expect(substr_count($footer, 'href="'.route('booking.lookup').'"'))->toBe(0);
})->with(['home', 'booking.lookup']);

it('แถว legal: © 2026 เรือไปเกาะ ชิดซ้าย + ลิงก์ "สำหรับเจ้าหน้าที่" ไป /login 1 ครั้ง ทั้งหน้า app และหน้าสถานะ · ไม่มี md:', function () {
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();
    $booking = app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 1, 'contact_name' => 'ทดสอบ',
        'contact_phone' => '081-234-5678', 'contact_email' => 'footer@example.test',
        'idempotency_key' => bin2hex(random_bytes(8)),
    ]);

    foreach ([route('home'), route('booking.lookup'), route('booking.show', $booking->access_token)] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        expect(substr_count($html, 'data-footer-legal'))->toBe(1)
            ->and(substr_count($html, 'สำหรับเจ้าหน้าที่'))->toBe(1)
            ->and(substr_count($html, 'href="'.route('login').'"'))->toBe(1)
            ->and($html)->toMatch('/text-slate-400" data-footer-legal>\s*<p>© 2026 เรือไปเกาะ<\/p>\s*<a [^>]*href="'.preg_quote(route('login'), '/').'"/');
    }
    expect(file_get_contents(resource_path('views/components/site-footer-legal.blade.php')))->not->toContain('md:');
});

it('ไม่แสดงบรรทัดเครดิตภาพปกในหน้าแรก /booking-lookup และหน้าสถานะ (component และ config ยังอยู่ ไม่ได้ใช้)', function () {
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();
    $booking = app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 1, 'contact_name' => 'ทดสอบ',
        'contact_phone' => '081-234-5678', 'contact_email' => 'credit@example.test',
        'idempotency_key' => bin2hex(random_bytes(8)),
    ]);

    foreach ([route('home'), route('booking.lookup'), route('booking.show', $booking->access_token)] as $url) {
        $this->get($url)->assertOk()->assertDontSee('data-cover-credits', false)->assertDontSee('เครดิตภาพปก')
            ->assertDontSee('Sry85')->assertDontSee('Vyacheslav Argenberg');
    }
    expect(file_exists(resource_path('views/components/cover-credits.blade.php')))->toBeTrue()
        ->and(config('ferry.cover_credits'))->toHaveKeys(['covers/koh-kood.jpg', 'covers/koh-mak.jpg']);
});
