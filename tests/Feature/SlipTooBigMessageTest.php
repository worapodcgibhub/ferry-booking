<?php

use App\Livewire\BookingStatus;
use App\Models\Booking;
use App\Models\Trip;
use App\Services\BookingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

// สลิปใหญ่เกิน 4 MB: ไฟล์ที่ถูกปฏิเสธตอนอัปโหลดทำให้ค่า $slip ว่างฝั่งเซิร์ฟเวอร์ ถ้าไม่เก็บข้อความฝั่งหน้าจอ หลังกดส่งจะเห็น "กรุณาแนบสลิปการโอน"
// (พิสูจน์จริงในเบราว์เซอร์ที่ภาพ E:\ferry-shots\step9-1\slip-*) เทสต์นี้ตรวจโครงของหน้าและข้อความฝั่งเซิร์ฟเวอร์

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
});

function acceptanceBookingForSlipTest(): Booking
{
    $trip = Trip::where('status', 'open')->where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();

    return app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 1, 'contact_name' => 'ทดสอบสลิป', 'contact_phone' => '0811111111',
        'contact_email' => 'slip@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

it('ขีดจำกัด 4 MB ไม่เปลี่ยน และหน้าสถานะส่งเพดานไบต์ให้ตัวตรวจฝั่งหน้าจอ', function () {
    expect(config('ferry.slip_max_kb'))->toBe(4096);
    $b = acceptanceBookingForSlipTest();
    Livewire::test(BookingStatus::class, ['token' => $b->access_token])
        ->assertSeeHtml('maxBytes: 4194304')->assertSeeHtml('x-on:livewire-upload-error="failed = true"')
        ->assertSeeHtml('data-slip-too-big')->assertSeeHtml('data-slip-upload-failed')
        ->assertSee('ไฟล์ใหญ่เกิน 4 MB')->assertSee('ถ่ายภาพหน้าจอสลิปแทน ไฟล์จะเล็กกว่า');
});

it('ข้อความฝั่งเซิร์ฟเวอร์ตอนสลิปเกินขนาดแนะนำให้ถ่ายภาพหน้าจอแทน', function () {
    Storage::fake('local');
    config(['livewire.temporary_file_upload.rules' => ['required', 'file']]);
    $b = acceptanceBookingForSlipTest();
    Livewire::test(BookingStatus::class, ['token' => $b->access_token])
        ->set('amount', $b->total_amount)->set('transferredAt', now()->subMinute()->format('Y-m-d\TH:i'))
        ->set('slip', UploadedFile::fake()->create('big.jpg', 5000, 'image/jpeg'))
        ->call('submitPayment')->assertHasErrors('slip')->assertSee('ไฟล์ใหญ่เกิน 4 MB')->assertSee('ถ่ายภาพหน้าจอสลิปแทน');
    expect($b->fresh()->payment_status)->toBe('unpaid');
});

it('ไฟล์ที่ไม่ใหญ่เกินยังส่งได้ตามปกติ', function () {
    Storage::fake('local');
    $b = acceptanceBookingForSlipTest();
    Livewire::test(BookingStatus::class, ['token' => $b->access_token])
        ->set('amount', $b->total_amount)->set('transferredAt', now()->subMinute()->format('Y-m-d\TH:i'))
        ->set('slip', UploadedFile::fake()->image('ok.png'))->call('submitPayment')->assertHasNoErrors();
    expect($b->fresh()->payment_status)->toBe('submitted');
});
