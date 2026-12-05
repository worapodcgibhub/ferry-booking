<?php

use App\Livewire\Reserve\Wizard;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * Wizard ขั้นที่ 5 "ตรวจสอบข้อมูลการจอง" ใช้งานจริง (ขั้นพัฒนาที่ 6):
 * ตัวนับเวลาให้กดชำระเงิน (ตัดสินฝั่งเซิร์ฟเวอร์), ต่อเวลา, ล็อก state, กดชำระเงินแล้วสร้างการจองจริง
 * ข้อมูลจาก DatabaseSeeder บน SQLite :memory: เวลาไทย 5 ธ.ค. 2026 09:00 น.
 */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

function smRoute(string $from, string $to): Route
{
    return Route::where('origin_port_id', Port::where('name', $from)->value('id'))
        ->where('destination_port_id', Port::where('name', $to)->value('id'))->firstOrFail();
}

function smOutTrip(): Trip
{
    return Trip::where('route_id', smRoute('ท่าเรือตราด', 'ท่าเรือเกาะกูด')->id)->where('departs_at', '2026-12-06 11:00:00')->firstOrFail();
}

function smRetTrip(): Trip
{
    return Trip::where('route_id', smRoute('ท่าเรือเกาะกูด', 'ท่าเรือตราด')->id)->where('departs_at', '2026-12-07 13:00:00')->firstOrFail();
}

/** เดินทั้ง flow จนถึงหน้าสรุป: ผู้ใหญ่ 2 + เด็ก 8 ขวบ 1 คน */
function smAtSummary(string $type = 'oneway')
{
    $c = Livewire::test(Wizard::class)->set('tripType', $type)->call('next')
        ->set('outDate', '2026-12-06')->call('pickOutbound', smOutTrip()->id)->call('next');
    if ($type === 'round') {
        $c->set('retDate', '2026-12-07')->call('pickReturn', smRetTrip()->id)->call('next');
    }
    $c->set('contactName', 'สมชาย ใจดี')->set('contactPhone', '081-234-5678')->set('emergencyPhone', '089-765-4321')->call('next')
        ->set('contactEmail', 'somchai@example.com')->set('arrivalBy', 'car')->call('next')
        ->set('adults', 2)->set('totalPax', 3)->set('childAges', [8])->call('next')
        ->call('next')->set('dropoffPlace', 'บ้านริมหาด')->call('next')->call('next');

    return $c->assertHasNoErrors()->assertSet('step', 5);
}

// ---------- A1 ตัวนับเวลาให้กดชำระเงิน ----------

it('เข้าหน้าสรุปแล้วเริ่มนับถอยหลังตาม ferry.payment_window_minutes (ค่าเริ่มต้น 5 นาที)', function () {
    expect(config('ferry.payment_window_minutes'))->toBe(5);

    smAtSummary()->assertSet('summaryStartedAt', now()->getTimestamp())
        ->assertSeeHtml('data-seconds="300"')->assertSee('05:00');
});

it('เวลาที่เหลือคำนวณจากเวลาเริ่มฝั่งเซิร์ฟเวอร์ ไม่ใช่จากเบราว์เซอร์', function () {
    config(['ferry.payment_window_minutes' => 2]);
    $c = smAtSummary()->assertSeeHtml('data-seconds="120"');

    $this->travel(45)->seconds();
    $c->call('$refresh')->assertSeeHtml('data-seconds="75"')->assertSee('01:15');
});

it('ค่า FERRY_PAYMENT_WINDOW_MINUTES ที่ว่างหรือไม่ใช่จำนวนเต็มบวก ใช้ 5', function (string $value, int $expected) {
    putenv("FERRY_PAYMENT_WINDOW_MINUTES={$value}");
    $_ENV['FERRY_PAYMENT_WINDOW_MINUTES'] = $_SERVER['FERRY_PAYMENT_WINDOW_MINUTES'] = $value;
    try {
        expect((require config_path('ferry.php'))['payment_window_minutes'])->toBe($expected);
    } finally {
        putenv('FERRY_PAYMENT_WINDOW_MINUTES');
        unset($_ENV['FERRY_PAYMENT_WINDOW_MINUTES'], $_SERVER['FERRY_PAYMENT_WINDOW_MINUTES']);
    }
})->with([['', 5], ['abc', 5], ['0', 5], ['-3', 5], ['2.5', 5], ['10', 10]]);

// ---------- A6 state ที่ผู้ใช้แก้ผ่าน Livewire ไม่ได้ ----------

it('state ที่ตั้งฝั่งเซิร์ฟเวอร์เท่านั้นแก้จากเบราว์เซอร์ไม่ได้', function (string $property, mixed $value) {
    $c = smAtSummary();

    expect(fn () => $c->set($property, $value))->toThrow(CannotUpdateLockedPropertyException::class);
})->with([
    'ขั้น' => ['step', 4],
    'หน้าย่อย' => ['sub', 2],
    'รอบขาไป' => ['outTripId', 1],
    'รอบขากลับ' => ['retTripId', 1],
    'เวลาเริ่มนับ' => ['summaryStartedAt', 9999999999],
    'ข้อความแจ้ง' => ['notice', 'ปลอม'],
    'เลือกเกาะกลับเอง' => ['retIslandTouched', true],
    'เลือกวันกลับเอง' => ['retDateTouched', true],
]);
