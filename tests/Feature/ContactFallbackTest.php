<?php

use App\Mail\BookingReceivedMail;
use App\Models\Booking;
use App\Models\Trip;
use App\Services\BookingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Mail;

// ไม่ตั้ง FERRY_BANK_* / FERRY_LINE_URL (เช่นโฮสต์จริงที่ยังไม่ใส่ค่า) → ลูกค้าต้องไม่เห็นบัญชี/LINE ปลอมใดๆ และได้ข้อความให้ติดต่อร้าน

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
});

function fbBooking(): Booking
{
    return app(BookingService::class)->create([
        'outbound_trip_id' => Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail()->id, 'passengers' => 1,
        'contact_name' => 'ก', 'contact_phone' => '0812345678', 'contact_email' => 'fb@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

it('ไม่ตั้งค่าบัญชี/LINE → หน้าสถานะและอีเมลบอกให้ติดต่อร้านเพื่อรับเลขบัญชี ไม่มีค่าปลอม', function () {
    config(['ferry.bank' => ['name' => '', 'account_name' => '', 'account_no' => ''], 'ferry.line_url' => '']);
    Mail::fake();
    $b = fbBooking();

    $this->get(route('booking.show', $b->access_token))->assertSee('ติดต่อร้านเพื่อรับเลขบัญชี')->assertDontSee('123-4-56789-0')->assertDontSee('Nettoday')->assertDontSee('line.me');
    Mail::assertSent(BookingReceivedMail::class, function ($m) {
        $html = $m->render();

        return str_contains($html, 'ติดต่อร้านเพื่อรับเลขบัญชี') && ! str_contains($html, '123-4-56789-0') && ! str_contains($html, 'Nettoday') && ! str_contains($html, 'line.me');
    });
});

it('ตั้งค่าครบ → แสดงบัญชีและ LINE ที่ตั้งไว้', function () {
    config(['ferry.bank' => ['name' => 'ธนาคารทดสอบ', 'account_name' => 'ร้านทดสอบ', 'account_no' => '000-0-00000-0'], 'ferry.line_url' => 'https://line.me/ti/p/~test-shop']);
    $b = fbBooking();

    $this->get(route('booking.show', $b->access_token))->assertSee('000-0-00000-0')->assertSee('ธนาคารทดสอบ')->assertDontSee('ติดต่อร้านเพื่อรับเลขบัญชี');
});
