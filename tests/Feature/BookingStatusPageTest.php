<?php

use App\Livewire\BookingStatus;
use App\Models\Booking;
use App\Models\Trip;
use App\Services\BookingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * หน้าสถานะการจอง/ชำระเงิน/แนบสลิปที่ลูกค้าเห็น (ขั้น 7A): ข้อมูลบัญชีมาจาก config (.env) เท่านั้น
 * ไม่มีข้อความระบบทดสอบ ไม่แสดงเครดิตภาพปก (H2a) และวันที่เป็นตัวเลข ค.ศ.
 */
beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    Mail::fake();
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
    // ค่าใน .env ของเครื่องต้องไม่มีผลกับเทสต์
    config(['ferry.bank' => ['name' => '', 'account_name' => '', 'account_no' => '']]);
});

function stBooking(): Booking
{
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->orderBy('id')->firstOrFail();

    return app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 2, 'contact_name' => 'สมหญิง ใจดี',
        'contact_phone' => '0812345678', 'contact_email' => 'st@example.test',
        'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

function stBank(array $override = []): void
{
    config(['ferry.bank' => $override + ['name' => 'ธนาคารสำหรับเทสต์', 'account_name' => 'ผู้รับโอนเทสต์', 'account_no' => '999-9-99999-9']]);
}

function stPage(Booking $b)
{
    return test()->get(route('booking.show', $b->access_token))->assertOk();
}

// ---------- กล่องโอนเงิน ----------

it('ตั้งค่าบัญชีครบ: แสดงกล่องโอนเงินพร้อมธนาคาร ชื่อบัญชี เลขบัญชี ยอด และปุ่มคัดลอกเลขบัญชี', function () {
    stBank();
    $b = stBooking();

    stPage($b)->assertSee('data-transfer-box', false)->assertSee('ธนาคารสำหรับเทสต์')->assertSee('ผู้รับโอนเทสต์')
        ->assertSee('999-9-99999-9')->assertSee(number_format($b->total_amount).' บาท')->assertSee('คัดลอกเลขบัญชี');
});

it('ค่าบัญชีว่างทั้งหมดหรือขาดบางค่า: ซ่อนกล่องโอนเงิน ยังแจ้งโอนได้และบอกให้สอบถามก่อนโอน', function (array $bank) {
    config(['ferry.bank' => $bank]);
    $b = stBooking();

    stPage($b)->assertDontSee('data-transfer-box', false)->assertDontSee('คัดลอกเลขบัญชี')
        ->assertDontSee('999-9-99999-9')->assertSee('สอบถามช่องทางโอนเงิน')->assertSee('แจ้งโอนและแนบสลิป');
})->with([
    'ว่างทั้งหมด' => [['name' => '', 'account_name' => '', 'account_no' => '']],
    'ขาดเลขบัญชี' => [['name' => 'ธนาคารสำหรับเทสต์', 'account_name' => 'ผู้รับโอนเทสต์', 'account_no' => '']],
    'ขาดชื่อธนาคาร' => [['name' => '', 'account_name' => 'ผู้รับโอนเทสต์', 'account_no' => '999-9-99999-9']],
]);

it('config อ่านบัญชีจาก .env และค่าเริ่มต้นในโค้ดว่างทุกช่อง', function () {
    $keys = ['FERRY_BANK_NAME', 'FERRY_BANK_ACCOUNT_NAME', 'FERRY_BANK_ACCOUNT_NO'];
    $saved = array_map(fn ($k) => [$_ENV[$k] ?? null, $_SERVER[$k] ?? null], $keys);
    $set = function (string $key, ?string $value) {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        } else {
            putenv("{$key}={$value}");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
    };
    try {
        array_map(fn ($k) => $set($k, null), $keys);
        expect((require config_path('ferry.php'))['bank'])->toBe(['name' => '', 'account_name' => '', 'account_no' => '']);

        array_map(fn ($k) => $set($k, " {$k} "), $keys);
        expect((require config_path('ferry.php'))['bank'])->toBe(['name' => 'FERRY_BANK_NAME', 'account_name' => 'FERRY_BANK_ACCOUNT_NAME', 'account_no' => 'FERRY_BANK_ACCOUNT_NO']);
    } finally {
        foreach ($keys as $i => $k) {
            $set($k, $saved[$i][0] ?? $saved[$i][1]);
        }
    }
});

// ---------- เนื้อหาตามสถานะ ----------

it('รอแจ้งโอน: เลขจอง สถานะ เวลาที่เหลือ ขั้นตอนถัดไป และวันเดินทางเป็นตัวเลข ค.ศ.', function () {
    $b = stBooking();
    $leg = $b->legs->first();

    stPage($b)->assertSee($b->reference)->assertSee('ส่งคำขอจองแล้ว')->assertSee('สถานะการจอง: รอดำเนินการ')
        ->assertSee(date_numeric($leg->trip->departs_at))->assertDontSeeText('2569')->assertDontSeeText('2026-12')->assertDontSeeText('พ.ศ.')
        ->assertSee('data-deadline="'.$b->expires_at->timestamp.'"', false)
        ->assertSee('ขั้นต่อไป')->assertSee('data-progress-current="1"', false);
});

it('ขั้นความคืบหน้าตามสถานะการชำระเงิน', function () {
    $b = stBooking();
    app(BookingService::class)->submitPayment($b, $b->total_amount, now(), UploadedFile::fake()->image('s.jpg'));

    stPage($b)->assertSee('data-progress-current="2"', false)->assertSee('รอทีมงานตรวจยอด')
        ->assertDontSee('data-deadline', false)->assertDontSee('data-transfer-box', false);
});

it('ยกเลิกแล้ว: ไม่มีแถบความคืบหน้า ฟอร์มแจ้งโอน หรือเวลาที่เหลือ มีปุ่มจองใหม่', function () {
    stBank();
    $b = stBooking();
    app(BookingService::class)->release($b, 'cancelled');

    stPage($b)->assertSee('การจองถูกยกเลิก')->assertSee('จองใหม่')->assertDontSee('data-progress-current', false)
        ->assertDontSee('data-deadline', false)->assertDontSee('data-transfer-box', false)->assertDontSee('แจ้งโอนและแนบสลิป');
});

it('ช่องวันเวลาโอนแสดงเป็น dd/mm/yyyy HH:mm', function () {
    Livewire::test(BookingStatus::class, ['token' => stBooking()->access_token])
        ->assertSeeHtml('data-datetime-display')->assertSee('05/12/2026 09:00')->assertDontSeeText('2569');
});

// ---------- สิ่งที่ลูกค้าต้องไม่เห็น / ต้องเห็น ----------

it('ไม่มีข้อความระบบทดสอบบนหน้าที่ลูกค้าเห็น', function (string $path) {
    stBank();
    $url = $path === 'booking' ? route('booking.show', stBooking()->access_token) : $path;

    $this->get($url)->assertOk()->assertDontSee('ระบบทดสอบ')->assertDontSee('ข้อมูลทดสอบ')->assertDontSee('ข้อมูลสมมติ');
})->with(['booking', '/', '/booking-lookup']);

it('เครดิตภาพปกไม่แสดงที่ท้ายหน้าสถานะการจองและหน้าแรก (H2a: เอาออกจากการแสดงผล)', function (string $path) {
    $url = $path === 'booking' ? route('booking.show', stBooking()->access_token) : $path;

    $this->get($url)->assertOk()->assertDontSee('data-cover-credits', false)->assertDontSee('เครดิตภาพปก')
        ->assertDontSee('Sry85')->assertDontSee('Vyacheslav Argenberg');
})->with(['booking', '/']);

it('เหลือเวลาเกิน 2 ชั่วโมง (ขอหลักฐานใหม่): บอกเป็นชั่วโมง ไม่นับเป็นนาทีหลักพัน', function () {
    $b = stBooking();
    $b->update(['payment_status' => 'rejected', 'expires_at' => now()->addHours(24)->subMinute()]);

    stPage($b)->assertSee('data-deadline="'.$b->expires_at->timestamp.'"', false)
        ->assertSeeInOrder(['เหลือเวลาประมาณ', '23 ชั่วโมง'])->assertDontSee('role="timer" aria-live', false);
});
