<?php

use App\Mail\BookingConfirmedMail;
use App\Mail\BookingReceivedMail;
use App\Models\Booking;
use App\Models\Trip;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/*
 * อีเมลตอนรับคำขอจองและตอนยืนยัน (ขั้น 7A): เลขจอง รายละเอียดเที่ยว ผู้จอง ยอดรวม วิธีชำระ
 * วิธีชำระใช้บัญชีจาก config (.env) ถ้าไม่ตั้งค่าไม่แสดงบัญชี
 */
beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    Mail::fake();
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
    config(['ferry.bank' => ['name' => 'ธนาคารสำหรับเทสต์', 'account_name' => 'ผู้รับโอนเทสต์', 'account_no' => '999-9-99999-9']]);
});

function mailBooking(): Booking
{
    $out = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->orderBy('id')->firstOrFail();
    $ret = Trip::where('route_id', $out->route->reverse()->id)->where('departs_at', '>', $out->arrives_at)->orderBy('departs_at')->orderBy('id')->firstOrFail();

    return app(BookingService::class)->create([
        'outbound_trip_id' => $out->id, 'return_trip_id' => $ret->id, 'passengers' => 2, 'contact_name' => 'สมหญิง ใจดี',
        'contact_phone' => '0812345678', 'contact_email' => 'mail@example.test',
        'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

function mailConfirm(Booking $b): void
{
    $staff = User::where('email', 'staff@demo.test')->firstOrFail();
    app(BookingService::class)->submitPayment($b, $b->total_amount, now(), UploadedFile::fake()->image('s.jpg'));
    app(BookingService::class)->confirm($b->fresh(), $staff);
}

/** HTML ของอีเมลฉบับที่ส่ง (ตรวจว่าส่งถึงผู้จองฉบับเดียว) */
function sentHtml(string $class): string
{
    Mail::assertSent($class, 1);
    $mail = Mail::sent($class)->first();
    expect($mail->hasTo('mail@example.test'))->toBeTrue();

    return $mail->render();
}

function expectBookingDetails(string $html, Booking $b): void
{
    expect($html)->toContain($b->reference)
        ->toContain('สมหญิง ใจดี')->toContain('0812345678')->toContain('mail@example.test')
        ->toContain('ขาไป')->toContain('ขากลับ')->toContain('ผู้โดยสาร 2 คน')
        ->toContain(number_format($b->total_amount).' บาท')
        ->toContain(route('booking.show', $b->access_token));
    foreach ($b->legs as $leg) {
        expect($html)->toContain(date_numeric($leg->trip->departs_at))->toMatch('#\d{2}/\d{2}/\d{4}#')->not->toContain('พ.ศ.')
            ->toContain($leg->trip->departs_at->format('H:i'))->toContain($leg->trip->arrives_at->format('H:i'))
            ->toContain($leg->trip->route->origin->name)->toContain($leg->trip->route->destination->name)
            ->toContain(number_format($leg->amount).' บาท');
    }
}

/** สี CI + ฟอนต์ Prompt แบบ inline (โปรแกรมอีเมลไม่โหลด CSS ของเว็บ) และไม่มีข้อความระบบทดสอบ */
function expectCiMail(string $html): void
{
    expect($html)->toContain('lang="th"')->toContain('Prompt')->toContain('#0558C8')->toContain('#14193A')
        ->not->toContain('ระบบทดสอบ')->not->toContain('ข้อมูลทดสอบ')->not->toContain('class=')->not->toContain('2026-12');
}

it('อีเมลรับคำขอจอง: เลขจอง เที่ยว ผู้จอง ยอดรวม วิธีชำระ และเวลาหมดอายุ', function () {
    $b = mailBooking();
    $html = sentHtml(BookingReceivedMail::class);

    expectBookingDetails($html, $b);
    expectCiMail($html);
    expect($html)->toContain('วิธีชำระเงิน')->toContain('ธนาคารสำหรับเทสต์')->toContain('ผู้รับโอนเทสต์')->toContain('999-9-99999-9')
        ->toContain('แนบสลิป')->toContain(datetime_numeric($b->expires_at))->toMatch('#\d{2}/\d{2}/\d{4} \d{2}:\d{2} น\.#')->toContain('#F4720C');
});

it('อีเมลรับคำขอจอง: ไม่ได้ตั้งค่าบัญชี ไม่แสดงบัญชี บอกให้ติดต่อร้านเพื่อรับเลขบัญชี', function () {
    config(['ferry.bank' => ['name' => '', 'account_name' => '', 'account_no' => '']]);
    $b = mailBooking();
    $html = sentHtml(BookingReceivedMail::class);

    expectBookingDetails($html, $b);
    expect($html)->not->toContain('เลขบัญชี:')->not->toContain('999-9-99999-9')->toContain('ติดต่อร้านเพื่อรับเลขบัญชี');
});

it('อีเมลยืนยันการจอง: เลขจอง เที่ยว ผู้จอง ยอดรวม และวิธีชำระที่ตรวจแล้ว', function () {
    $b = mailBooking();
    mailConfirm($b);
    $html = sentHtml(BookingConfirmedMail::class);

    expectBookingDetails($html, $b);
    expectCiMail($html);
    expect($html)->toContain('วิธีชำระเงิน')->toContain('โอนเงินผ่านธนาคาร')->toContain('ตรวจยอดแล้ว')
        ->toContain('#0C9474')->toContain('30 นาที')
        ->not->toContain('999-9-99999-9'); // ยืนยันแล้วไม่ชวนให้โอนซ้ำ
});

it('ข้อความที่ลูกค้ากรอกถูก escape ในอีเมล', function () {
    $b = mailBooking();
    $b->update(['contact_name' => '<a href="https://evil.test">กดที่นี่</a>']);

    expect((new BookingReceivedMail($b->fresh()))->render())->not->toContain('<a href="https://evil.test">')->toContain('&lt;a href=');
});
