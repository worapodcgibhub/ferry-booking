<?php

use App\Livewire\Admin\BookingDetail;
use App\Models\Booking;
use App\Models\Trip;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;

// อีเมลส่งไม่สำเร็จ (SMTP ล้ม) ต้องไม่ทำให้การจองหรือหน้าล้ม มีการ report() และเจ้าหน้าที่เห็นว่าต้องติดต่อลูกค้าเอง

const MAIL_WARNING = 'ส่งอีเมลไม่สำเร็จ ติดต่อลูกค้าเอง';

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    $this->staff = User::where('email', 'staff@demo.test')->firstOrFail();
});

function mailFailBooking(): Booking
{
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();

    return app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 2, 'contact_name' => 'สมหญิง',
        'contact_phone' => '0812345678', 'contact_email' => 'mf@example.test',
        'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

function smtpDown(): void
{
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
}

it('ยืนยันการจองขณะ SMTP ล้ม: ไม่โยน error การจองยืนยันแล้ว มีการ log และหน้าแอดมินบอกให้ติดต่อลูกค้าเอง', function () {
    Mail::fake();
    $b = mailFailBooking();
    $b->update(['payment_status' => 'submitted']);
    Exceptions::fake();
    smtpDown();
    $this->actingAs($this->staff);

    Livewire::test(BookingDetail::class, ['booking' => $b])->call('confirm')
        ->assertSee('ยืนยันการจองแล้ว')->assertSee(MAIL_WARNING, false)->assertDontSee('ส่งอีเมลยืนยันให้ลูกค้าแล้ว');

    expect($b->fresh()->booking_status)->toBe('confirmed')->and($b->fresh()->payment_status)->toBe('verified');
    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'smtp down');
    // เปิดหน้าใหม่ภายหลังก็ยังเห็น
    $this->get(route('admin.bookings.show', $b))->assertOk()->assertSee(MAIL_WARNING)->assertSee('อีเมลยืนยันการจอง');
});

it('อีเมลรับคำขอส่งไม่สำเร็จ: การจองสำเร็จ และหน้าแอดมินของการจองนั้นบอกให้ติดต่อลูกค้าเอง', function () {
    Exceptions::fake();
    smtpDown();

    $b = mailFailBooking();

    expect($b->booking_status)->toBe('pending');
    Exceptions::assertReported(RuntimeException::class);
    $this->actingAs($this->staff)->get(route('admin.bookings.show', $b))->assertOk()
        ->assertSee(MAIL_WARNING)->assertSee('อีเมลรับคำขอจอง');
});

it('ล้มทั้งสองฉบับ: บันทึกไว้ครบทั้งสองรายการ', function () {
    Exceptions::fake();
    smtpDown();
    $b = mailFailBooking();
    $b->update(['payment_status' => 'submitted']);

    app(BookingService::class)->confirm($b, $this->staff);

    expect($b->fresh()->staff_note)->toContain('อีเมลรับคำขอจอง')->toContain('อีเมลยืนยันการจอง');
});

it('SMTP จริงที่ต่อไม่ติด: จองและยืนยันได้ตามปกติ และรายงาน TransportException', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    Mail::purge('smtp');
    Exceptions::fake();

    $b = mailFailBooking();
    $b->update(['payment_status' => 'submitted']);
    app(BookingService::class)->confirm($b, $this->staff);

    expect($b->fresh()->booking_status)->toBe('confirmed');
    Exceptions::assertReported(TransportException::class);
});

it('ส่งอีเมลสำเร็จ: ไม่มีคำเตือน', function () {
    Mail::fake();
    $b = mailFailBooking();
    $b->update(['payment_status' => 'submitted']);
    $this->actingAs($this->staff);

    Livewire::test(BookingDetail::class, ['booking' => $b])->call('confirm')->assertDontSee(MAIL_WARNING);

    expect($b->fresh()->staff_note)->toBeNull();
});

it('SMTP มี timeout เพื่อไม่ให้หน้าเว็บค้างจนถูกตัดก่อนดักข้อผิดพลาดได้', function () {
    // ค่าเริ่มต้น 5 วินาที (ลูกค้าไม่ต้องรอนานตอนกดชำระ) ยังตั้งทับได้ด้วย MAIL_TIMEOUT ใน env
    expect(file_get_contents(base_path('config/mail.php')))->toContain("env('MAIL_TIMEOUT', 5)")
        ->and(file_get_contents(base_path('.env.example')))->toContain('MAIL_TIMEOUT=5')
        ->and(config('mail.mailers.smtp.timeout'))->toBe((int) (env('MAIL_TIMEOUT') ?? 5));
});

it('error อีเมลถูกเขียนลงไฟล์ log จริง พร้อมเลขจอง และไม่มีอีเมลลูกค้า', function () {
    $file = storage_path('logs/mail-failure-test-'.bin2hex(random_bytes(4)).'.log');
    config([
        'logging.default' => 'stack', 'logging.channels.stack.channels' => ['single'],
        'logging.channels.single.path' => $file, 'logging.channels.single.level' => 'debug',
    ]);
    app('log')->forgetChannel('stack');
    app('log')->forgetChannel('single');
    smtpDown();

    try {
        $b = mailFailBooking();
        $log = (string) @file_get_contents($file);
    } finally {
        @unlink($file);
    }

    expect($log)->toContain('ส่งอีเมลไม่สำเร็จ: อีเมลรับคำขอจอง การจอง '.$b->reference)
        ->toContain('smtp down')->not->toContain('mf@example.test');
});

it('ข้อความเตือนอีเมลล้มขึ้นแถบเดียวต่อการจอง แม้ล้มสองฉบับ และระบุฉบับที่ล้ม', function () {
    Exceptions::fake();
    smtpDown();
    $b = mailFailBooking();
    $b->update(['payment_status' => 'submitted']);
    app(BookingService::class)->confirm($b, $this->staff);
    $b->update(['staff_note' => $b->fresh()->staff_note."\nลูกค้าขอเปลี่ยนเที่ยว"]);

    $html = $this->actingAs($this->staff)->get(route('admin.bookings.show', $b))->assertOk()->getContent();

    expect(substr_count($html, MAIL_WARNING))->toBe(1)
        ->and($html)->toContain('อีเมลรับคำขอจอง')->toContain('อีเมลยืนยันการจอง')
        ->and(substr_count($html, 'หมายเหตุทีมงาน:'))->toBe(1)->and($html)->toContain('ลูกค้าขอเปลี่ยนเที่ยว');

    // ยืนยันผ่านหน้าแอดมิน: แถบเขียวไม่ซ้ำข้อความเตือน
    $b2 = mailFailBooking();
    $b2->update(['payment_status' => 'submitted']);
    Livewire::test(BookingDetail::class, ['booking' => $b2])->call('confirm')->assertSee('ยืนยันการจองแล้ว');
    $page = $this->get(route('admin.bookings.show', $b2))->getContent();
    expect(substr_count($page, MAIL_WARNING))->toBe(1);
});
