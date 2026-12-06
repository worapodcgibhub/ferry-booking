<?php

use App\Exceptions\BookingException;
use App\Exceptions\PriceChangedException;
use App\Livewire\Reserve\Wizard;
use App\Models\Booking;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Services\BookingService;
use App\Services\WizardOptions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
    'ยอดที่แสดง' => ['shownTotal', 1],
    'hash ที่ยืนยัน' => ['confirmedHash', 'ปลอม'],
    'ข้อความบนหน้าสรุป' => ['summaryNotice', 'ปลอม'],
    'สีของข้อความบนหน้าสรุป' => ['summaryNoticeVariant', 'info'],
    'โหมดแก้ไข' => ['editing', true],
    'เหตุที่ล้างรอบขากลับ' => ['retResetReason', 'ปลอม'],
    'รอบขากลับที่ชน' => ['retClashTripId', 1],
]);

// ---------- A4 กดชำระเงิน: ตรวจซ้ำทั้งหมดฝั่งเซิร์ฟเวอร์ แล้วสร้างการจองจริง ----------

it('กดชำระเงิน: สร้างการจองจริง ได้เลข BK กันที่นั่ง แล้วพาไปหน้าสถานะการจอง', function () {
    $out = smOutTrip();
    $c = smAtSummary();
    $shown = $c->get('shownTotal');
    expect($shown)->toBeGreaterThan(0)->and(Booking::count())->toBe(0);

    $c->call('pay');

    $b = Booking::sole();
    $c->assertRedirect(route('booking.show', $b->access_token));
    expect($b->reference)->toMatch('/^BK261205\d{4}$/')
        ->and($b->total_amount)->toBe($shown)
        ->and($b->passengers)->toBe(3)->and($b->child_ages)->toBe([8])
        ->and($b->contact_name)->toBe('สมชาย ใจดี')->and($b->contact_email)->toBe('somchai@example.com')
        ->and($b->arrival_by)->toBe('car')->and($b->has_pet)->toBeFalse()->and($b->dropoff_place)->toBe('บ้านริมหาด')
        ->and($b->trip_type)->toBe('oneway')->and($b->legs)->toHaveCount(1)
        ->and($b->expires_at->equalTo(now()->addMinutes(config('ferry.hold_minutes'))))->toBeTrue()
        ->and($out->fresh()->seats_taken)->toBe($out->seats_taken + 3);
});

it('ไป-กลับ: กดชำระเงินแล้วได้การจองสองขา ยอดตรงกับที่แสดง', function () {
    $c = smAtSummary('round');
    $c->call('pay');

    $b = Booking::sole();
    expect($b->trip_type)->toBe('round')->and($b->legs)->toHaveCount(2)
        ->and($b->legs->pluck('trip_id')->all())->toBe([smOutTrip()->id, smRetTrip()->id])
        ->and($b->total_amount)->toBe($c->get('shownTotal'));
});

it('แก้อายุเด็กเป็นค่าที่ผิดหลังเข้าหน้าสรุป: ไม่สร้างการจอง และพากลับไปหน้าที่ต้องแก้', function (array $ages) {
    smAtSummary()->set('childAges', $ages)->call('pay')
        ->assertNoRedirect()->assertSet('step', 4)->assertSet('sub', 3)->assertHasErrors('childAges.0');
    expect(Booking::count())->toBe(0);
})->with([[[-1]], [['abc']], [[null]], [[99]]]);

it('เพิ่มจำนวนเด็กหลังเข้าหน้าสรุป (ไม่มีอายุ): ไม่สร้างการจอง', function () {
    smAtSummary()->set('children', 2)->call('pay')
        ->assertNoRedirect()->assertSet('step', 4)->assertSet('sub', 3)->assertHasErrors('childAges.1');
    expect(Booking::count())->toBe(0);
});

it('ข้อมูลเปลี่ยนหลังตรวจสอบ (แม้จะถูกรูปแบบ): หยุดและให้ตรวจสอบใหม่ก่อน กดอีกครั้งจึงจองตามข้อมูลใหม่', function () {
    $c = smAtSummary()->set('childAges', [3])->set('contactName', 'คนอื่น')->call('pay')
        ->assertNoRedirect()->assertSet('step', 5)->assertSee('ข้อมูลการจองมีการเปลี่ยนแปลง');
    expect(Booking::count())->toBe(0);

    $c->call('pay');
    expect(Booking::sole()->child_ages)->toBe([3])->and(Booking::sole()->contact_name)->toBe('คนอื่น');
});

it('ราคาเปลี่ยนระหว่างอยู่หน้าสรุป: หยุด แจ้งราคาใหม่ กดอีกครั้งจึงจองด้วยราคาใหม่', function () {
    $c = smAtSummary();
    $old = $c->get('shownTotal');
    smOutTrip()->update(['price' => smOutTrip()->price + 100]);

    $c->call('pay')->assertNoRedirect()->assertSet('step', 5)
        ->assertSee('ราคาเปลี่ยนจาก '.number_format($old).' บาท เป็น '.number_format($old + 300).' บาท')
        ->assertSet('shownTotal', $old + 300);
    expect(Booking::count())->toBe(0);

    $c->call('pay');
    expect(Booking::sole()->total_amount)->toBe($old + 300);
});

it('ที่นั่งไม่พอตอนกดชำระเงิน: ไม่สร้างการจอง และพาไปเลือกรอบใหม่โดยข้อมูลไม่หาย', function () {
    $c = smAtSummary();
    smOutTrip()->update(['seats_taken' => smOutTrip()->capacity - 2]);

    $c->call('pay')->assertNoRedirect()->assertSet('step', 2)->assertSet('outTripId', null)
        ->assertSee('ที่นั่งไม่พอ')->assertSet('contactName', 'สมชาย ใจดี')->assertSet('childAges', [8]);
    expect(Booking::count())->toBe(0);
});

it('กดชำระเงินหลังหมดเวลา: เซิร์ฟเวอร์ปฏิเสธ ไม่สร้างการจอง', function () {
    $c = smAtSummary();
    $this->travel(5)->minutes();

    $c->call('pay')->assertNoRedirect()->assertSee('หมดเวลา');
    expect(Booking::count())->toBe(0);
});

it('หน้าสรุปมีปุ่มชำระเงินที่กดได้ แทนปุ่มถัดไปที่ล็อกอยู่', function () {
    smAtSummary()->assertSeeHtml('$wire.pay()')->assertSee('ชำระเงิน')->assertDontSeeHtml('nav-next-locked');
});

// ---------- A5 กดซ้ำ / เปิดสองแท็บ ไม่สร้างการจองซ้ำ ----------

it('ปุ่มชำระเงินกันกดซ้ำฝั่งเบราว์เซอร์ทั้ง wire:loading และ Alpine flag ที่ค้างไว้จนคำขอจบ', function () {
    preg_match('/<button(?:[^>"]|"[^"]*")*wire:key="nav-pay"(?:[^>"]|"[^"]*")*>/', smAtSummary()->html(), $m);
    expect($m[0] ?? '')->toContain('x-data="{ busy: false }"')
        ->toContain('x-on:click="if (busy) return; busy = true; $wire.pay().finally(() => busy = false)"')
        ->toContain('x-bind:disabled="busy"')->toContain('wire:loading.attr="disabled"')->toContain('wire:target="pay"');
});


it('กดชำระเงินซ้ำสองครั้ง ได้การจองเดียว และที่นั่งถูกกันครั้งเดียว', function () {
    $out = smOutTrip();
    $c = smAtSummary();
    $c->call('pay');
    $first = Booking::sole();

    $c->call('pay')->assertRedirect(route('booking.show', $first->access_token));
    expect(Booking::count())->toBe(1)->and($out->fresh()->seats_taken)->toBe($out->seats_taken + 3);
});

it('สองแท็บใน session เดียวกัน ข้อมูลการจองเดียวกัน: แท็บที่สองพาไปการจองเดิม ไม่สร้างใหม่', function () {
    $tab1 = smAtSummary();
    $tab2 = smAtSummary();
    $tab1->call('pay');
    $tab2->call('pay')->assertRedirect(route('booking.show', Booking::sole()->access_token));

    expect(Booking::count())->toBe(1);
});

it('การจองเดิมหมดอายุหรือถูกยกเลิกแล้ว: กดชำระเงินด้วยข้อมูลเดิมได้การจองใหม่ ไม่ใช่การจองที่ใช้ไม่ได้', function (string $status) {
    smAtSummary()->call('pay');
    $old = Booking::sole();
    $old->update(['booking_status' => $status, 'seats_released_at' => now()]);

    $c = smAtSummary();
    $c->call('pay');
    $new = Booking::latest('id')->first();

    expect(Booking::count())->toBe(2)->and($new->id)->not->toBe($old->id)->and($new->booking_status)->toBe('pending');
    $c->assertRedirect(route('booking.show', $new->access_token));
})->with(['expired', 'cancelled']);

it('การจองเดิมยังรอชำระแต่เลยเวลากันที่นั่งแล้ว: ได้การจองใหม่', function () {
    smAtSummary()->call('pay');
    $old = Booking::sole();
    $this->travel(config('ferry.hold_minutes') + 1)->minutes();

    $c = smAtSummary();
    $c->call('pay');
    expect(Booking::count())->toBe(2)->and(Booking::latest('id')->first()->id)->not->toBe($old->id);
});

// ---------- A2 หมดเวลา / ต่อเวลา ----------

it('หมดเวลา: แสดงข้อความชัดเจนและปุ่มต่อเวลา ปุ่มชำระเงินกดไม่ได้', function () {
    $c = smAtSummary();
    $this->travel(5)->minutes();

    $html = $c->call('$refresh')->assertSee('หมดเวลากดชำระเงิน')->assertSeeHtml('wire:click="extend"')
        ->assertDontSeeHtml('data-seconds=')->html();
    expect($html)->toMatch('/<button[^>]*wire:key="nav-pay-expired"[^>]*\sdisabled/')
        ->not->toContain('$wire.pay()');
});

it('ยังไม่หมดเวลา: ไม่มีปุ่มต่อเวลา', function () {
    $c = smAtSummary();
    $this->travel(4)->minutes();

    $c->call('$refresh')->assertDontSee('หมดเวลากดชำระเงิน')->assertDontSeeHtml('wire:click="extend"')->assertSeeHtml('data-seconds="60"');
});

it('ต่อเวลา: ที่นั่งและราคายังเหมือนเดิม เริ่มนับใหม่ แล้วกดชำระเงินได้', function () {
    $c = smAtSummary();
    $this->travel(6)->minutes();

    $c->call('extend')->assertSet('step', 5)->assertSet('summaryStartedAt', now()->getTimestamp())
        ->assertSeeHtml('data-seconds="300"')->assertDontSee('หมดเวลากดชำระเงิน');
    $c->call('pay');
    expect(Booking::count())->toBe(1);
});

it('ต่อเวลา: ที่นั่งไม่พอแล้ว แจ้งภาษาไทยและพาไปเลือกรอบใหม่ ข้อมูลไม่หาย', function () {
    $c = smAtSummary();
    $this->travel(6)->minutes();
    smOutTrip()->update(['seats_taken' => smOutTrip()->capacity - 1]);

    $c->call('extend')->assertSet('step', 2)->assertSet('outTripId', null)->assertSee('ที่นั่งไม่พอ')
        ->assertSet('contactName', 'สมชาย ใจดี')->assertSet('childAges', [8]);
    expect(Booking::count())->toBe(0);
});

it('ต่อเวลา: ราคาเปลี่ยน แจ้งราคาใหม่ให้ยืนยัน เริ่มนับใหม่ แล้วจองด้วยราคาใหม่', function () {
    $c = smAtSummary();
    $old = $c->get('shownTotal');
    $this->travel(6)->minutes();
    smOutTrip()->update(['price' => smOutTrip()->price - 50]);

    $c->call('extend')->assertSet('step', 5)->assertSet('shownTotal', $old - 150)
        ->assertSee('ราคาเปลี่ยนจาก '.number_format($old).' บาท เป็น '.number_format($old - 150).' บาท')
        ->assertSeeHtml('data-seconds="300"');
    expect(Booking::count())->toBe(0);

    $c->call('pay');
    expect(Booking::sole()->total_amount)->toBe($old - 150);
});

// ---------- A3 ย้อนกลับ / แก้ไขต่อหมวด ข้อมูลไม่หาย เริ่มนับใหม่เมื่อกลับมาหน้าสรุป ----------

it('ย้อนกลับจากหน้าสรุป: ไปหน้าย่อย 6/6 ข้อมูลไม่หาย กลับมาแล้วเริ่มนับเวลาใหม่', function () {
    $c = smAtSummary();
    $this->travel(3)->minutes();

    $c->call('back')->assertSet('step', 4)->assertSet('sub', 6)
        ->assertSet('contactName', 'สมชาย ใจดี')->assertSet('childAges', [8])->assertSet('dropoffPlace', 'บ้านริมหาด');
    $c->call('next')->assertSet('step', 5)->assertSet('summaryStartedAt', now()->getTimestamp())->assertSeeHtml('data-seconds="300"');
});

it('ลิงก์แก้ไขต่อหมวดพาไปหน้าที่ถูกต้อง ข้อมูลไม่หาย', function (string $section, int $step, int $sub) {
    $html = smAtSummary('round')->call('edit', $section)->assertSet('step', $step)
        ->assertSet('contactName', 'สมชาย ใจดี')->assertSet('childAges', [8])
        ->assertSet('outTripId', smOutTrip()->id)->assertSet('retTripId', smRetTrip()->id);
    if ($step === 4) {
        $html->assertSet('sub', $sub);
    }
})->with([
    'เที่ยวเรือ' => ['trips', 2, 0],
    'ผู้จอง' => ['booker', 4, 1],
    'ผู้โดยสาร' => ['passengers', 4, 3],
    'ที่พัก' => ['stay', 4, 5],
]);

it('หน้าสรุปมีลิงก์แก้ไขครบทุกหมวด', function () {
    $c = smAtSummary();
    foreach (['trips', 'booker', 'passengers', 'stay'] as $section) {
        $c->assertSeeHtml("wire:click=\"edit('{$section}')\"");
    }
});

it('แก้ไขจำนวนผู้โดยสารแล้วกดถัดไปจนถึงหน้าสรุป: ยอดและเวลาเริ่มใหม่ตามข้อมูลใหม่', function () {
    $c = smAtSummary();
    $old = $c->get('shownTotal');
    $this->travel(2)->minutes();

    $c->call('edit', 'passengers')->set('childAges', [1])->call('next')->call('next')->call('next')->call('next')
        ->assertSet('step', 5)->assertSet('summaryStartedAt', now()->getTimestamp());
    expect($c->get('shownTotal'))->toBeLessThan($old);
    $c->call('pay');
    expect(Booking::sole()->child_ages)->toBe([1]);
});

it('หมวดที่ไม่มีอยู่จริงหรือเรียกนอกหน้าสรุป: ไม่เปลี่ยนหน้า', function () {
    smAtSummary()->call('edit', 'xyz')->assertSet('step', 5);
    Livewire::test(Wizard::class)->call('edit', 'booker')->assertSet('step', 1);
});

// ---------- 6.1 ปุ่ม "กลับไปหน้าสรุป" หลังกดแก้ไข ----------

function smTrip(string $from, string $to, string $departs): Trip
{
    return Trip::where('route_id', smRoute($from, $to)->id)->where('departs_at', $departs)->firstOrFail();
}

it('เดินตามปกติไม่เห็นปุ่มกลับไปหน้าสรุปในทุกขั้น', function () {
    $c = Livewire::test(Wizard::class)->assertDontSeeHtml('wire:click="backToSummary"')->call('next')
        ->assertDontSeeHtml('wire:click="backToSummary"')
        ->set('outDate', '2026-12-06')->call('pickOutbound', smOutTrip()->id)->call('next')
        ->assertDontSeeHtml('wire:click="backToSummary"');
    // ย้อนกลับจากหน้าสรุป (ไม่ใช่กดแก้ไข) ก็ไม่ถือว่ามาจากการแก้ไข
    smAtSummary()->call('back')->assertSet('step', 4)->assertDontSeeHtml('wire:click="backToSummary"');
});

it('กดแก้ไขแล้วเห็นปุ่มกลับไปหน้าสรุปทุกหมวด และเรียก backToSummary ตรงๆ โดยไม่ได้มาจากการแก้ไขไม่มีผล', function (string $section) {
    smAtSummary('round')->call('edit', $section)->assertSeeHtml('wire:click="backToSummary"')->assertSee('กลับไปหน้าสรุป');
    smAtSummary()->call('back')->call('backToSummary')->assertSet('step', 4)->assertSet('sub', 6);
})->with(['trips', 'booker', 'passengers', 'stay']);

it('กลับไปหน้าสรุปเมื่อข้อมูลครบ: เข้าหน้าสรุป เริ่มนับใหม่ ปุ่มหายไป', function () {
    $c = smAtSummary();
    $this->travel(3)->minutes();

    $c->call('edit', 'stay')->set('dropoffPlace', 'โรงแรมใหม่')->call('backToSummary')
        ->assertSet('step', 5)->assertSet('summaryStartedAt', now()->getTimestamp())->assertSeeHtml('data-seconds="300"')
        ->assertSee('โรงแรมใหม่')->assertDontSeeHtml('wire:click="backToSummary"');
    $c->call('pay');
    expect(Booking::sole()->dropoff_place)->toBe('โรงแรมใหม่');
});

it('แก้ข้อมูลให้ผิดแล้วกดกลับไปหน้าสรุป: ถูกส่งไปหน้านั้นพร้อม error ไม่เข้าหน้าสรุป', function (string $section, string $field, mixed $value, int $sub) {
    smAtSummary()->call('edit', $section)->set($field, $value)->call('backToSummary')
        ->assertSet('step', 4)->assertSet('sub', $sub)->assertHasErrors($field)
        ->assertSeeHtml('wire:click="backToSummary"');
    expect(Booking::count())->toBe(0);
})->with([
    'อีเมลผิด (แก้จากหมวดผู้จอง แต่อยู่หน้า 2/6)' => ['booker', 'contactEmail', 'not-an-email', 2],
    'ชื่อว่าง' => ['booker', 'contactName', '', 1],
    'อายุเด็กว่าง' => ['passengers', 'childAges.0', '', 3],
    'ที่พักยาวเกิน' => ['stay', 'pickupPlace', str_repeat('ก', 191), 5],
]);

it('แก้จำนวนผู้โดยสารแล้วกลับไปหน้าสรุป: ยอดและ hash คำนวณใหม่ จองได้ตามข้อมูลใหม่', function () {
    $c = smAtSummary();
    $old = $c->get('shownTotal');
    $oldHash = $c->get('confirmedHash');

    $c->call('edit', 'passengers')->set('totalPax', 4)->set('childAges', [8, 9])->call('backToSummary')->assertSet('step', 5);
    expect($c->get('shownTotal'))->toBeGreaterThan($old)->and($c->get('confirmedHash'))->not->toBe($oldHash);
    $c->assertSeeHtml('data-total="'.$c->get('shownTotal').'"');

    $c->call('pay');
    expect(Booking::sole()->passengers)->toBe(4)->and(Booking::sole()->total_amount)->toBe($c->get('shownTotal'));
});

it('กลับไปหน้าสรุปไม่ข้ามการตรวจที่นั่ง: เพิ่มผู้โดยสารเกินที่เหลือ พาไปเลือกรอบใหม่', function () {
    $c = smAtSummary();
    smOutTrip()->update(['seats_taken' => smOutTrip()->capacity - 3]); // เหลือ 3 ที่ พอสำหรับ 3 คนเดิม

    $c->call('edit', 'passengers')->set('totalPax', 4)->set('childAges', [8, 9])->call('backToSummary')
        ->assertSet('step', 2)->assertSet('outTripId', null)->assertSee('ที่นั่งไม่พอ')->assertNotSet('step', 5);
    expect(Booking::count())->toBe(0);
});

// ---------- 6.1 (5) ไป-กลับ: ขาไปที่แก้ใหม่ต้องไม่ขัดกับขากลับ ----------

/** ไป-กลับวันเดียว: ขาไป 6 ธ.ค. 11:00 (ถึง 12:10) ขากลับ 6 ธ.ค. 13:00 */
function smSameDayRound()
{
    $c = Livewire::test(Wizard::class)->call('next')
        ->set('outDate', '2026-12-06')->call('pickOutbound', smOutTrip()->id)->call('next')
        ->set('retDate', '2026-12-06')->call('pickReturn', smTrip('ท่าเรือเกาะกูด', 'ท่าเรือตราด', '2026-12-06 13:00:00')->id)->call('next')
        ->set('contactName', 'สมชาย ใจดี')->set('contactPhone', '081-234-5678')->set('emergencyPhone', '089-765-4321')->call('next')
        ->set('contactEmail', 'somchai@example.com')->set('arrivalBy', 'car')->call('next')
        ->set('adults', 2)->set('totalPax', 3)->set('childAges', [8])->call('next')
        ->call('next')->call('next')->call('next');

    return $c->assertHasNoErrors()->assertSet('step', 5);
}

it('ไป-กลับ: แก้รอบขาไปให้ถึงเกาะหลังรอบขากลับออก แล้วกดกลับไปหน้าสรุป: ไปหน้าเลือกขากลับพร้อมข้อความไทย', function () {
    $c = smSameDayRound()->call('edit', 'trips')
        ->call('pickOutbound', smTrip('ท่าเรือตราด', 'ท่าเรือเกาะกูด', '2026-12-06 14:00:00')->id)
        ->call('backToSummary');

    $c->assertSet('step', 3)->assertSet('retTripId', null)->assertNotSet('step', 5)
        ->assertSee('รอบขากลับเดิม (13:00 น.) ออกก่อนเรือขาไปรอบใหม่ถึงเกาะ กรุณาเลือกรอบขากลับใหม่');
    expect(Booking::count())->toBe(0);
});

it('ไป-กลับ: แก้วันไปให้ช้ากว่าวันกลับ แล้วกดกลับไปหน้าสรุป: ไปหน้าเลือกขากลับพร้อมข้อความไทย', function () {
    $c = smAtSummary('round')->call('edit', 'trips')->set('outDate', '2026-12-08')
        ->call('pickOutbound', smTrip('ท่าเรือตราด', 'ท่าเรือเกาะกูด', '2026-12-08 11:00:00')->id)
        ->call('backToSummary');

    $c->assertSet('step', 3)->assertSet('retTripId', null)->assertSet('retDate', '2026-12-08')
        ->assertSee('วันกลับเดิมอยู่ก่อนวันไปที่แก้ใหม่ จึงเลื่อนวันกลับเป็น 8 ธ.ค. 2569 กรุณาเลือกรอบขากลับใหม่');
    expect(Booking::count())->toBe(0);
});

it('ไป-กลับ: ที่นั่งขากลับไม่พอแล้ว กดกลับไปหน้าสรุป: ไปหน้าเลือกขากลับ บอกว่าเป็นรอบขากลับ', function () {
    $c = smAtSummary('round')->call('edit', 'booker');
    smRetTrip()->update(['seats_taken' => smRetTrip()->capacity - 2]);

    $c->call('backToSummary')->assertSet('step', 3)->assertSet('retTripId', null)
        ->assertSee('ที่นั่งไม่พอ: รอบขากลับ 13:00 น. เหลือ 2 ที่ แต่มีผู้โดยสาร 3 คน กรุณาเลือกรอบอื่น');
    expect(Booking::count())->toBe(0);
});

it('ไป-กลับ: รอบขากลับที่เลือกไว้ถูกปิดแล้ว กดกลับไปหน้าสรุป: ไปหน้าเลือกขากลับ', function () {
    $c = smAtSummary('round')->call('edit', 'stay');
    smRetTrip()->update(['status' => 'closed']);

    $c->call('backToSummary')->assertSet('step', 3)->assertSet('retTripId', null)->assertSee('รอบนี้เต็มหรือปิดจองแล้ว');
});

it('ไป-กลับ: เลือกขากลับใหม่แล้วกลับไปหน้าสรุปได้ (ปุ่มยังอยู่ระหว่างแก้)', function () {
    $c = smSameDayRound()->call('edit', 'trips')
        ->call('pickOutbound', smTrip('ท่าเรือตราด', 'ท่าเรือเกาะกูด', '2026-12-06 14:00:00')->id)
        ->call('backToSummary')->assertSet('step', 3)->assertSeeHtml('wire:click="backToSummary"')
        ->call('pickReturn', smTrip('ท่าเรือเกาะกูด', 'ท่าเรือตราด', '2026-12-06 16:00:00')->id)
        ->call('backToSummary')->assertSet('step', 5);
    $c->call('pay');
    expect(Booking::sole()->legs->pluck('trip_id')->all())->toBe([
        smTrip('ท่าเรือตราด', 'ท่าเรือเกาะกูด', '2026-12-06 14:00:00')->id,
        smTrip('ท่าเรือเกาะกูด', 'ท่าเรือตราด', '2026-12-06 16:00:00')->id,
    ]);
});

// ---------- B หน้าตาหน้าสรุป ----------

it('ผู้โดยสารแสดงเป็น "ผู้ใหญ่ | 2 คน" และ "เด็ก | 1 คน (อายุ 8 ปี)"', function () {
    smAtSummary()->assertSeeHtml('data-pax="adults">2 คน<')->assertSeeHtml('data-pax="children">1 คน (อายุ 8 ปี)<');
});

it('ไม่มีเด็ก: แถวเด็กแสดง "ไม่มี"', function () {
    $c = smAtSummary()->call('edit', 'passengers')->set('totalPax', 2)->call('next')->call('next')->call('next')->call('next')
        ->assertSet('step', 5)->assertSeeHtml('data-pax="children">ไม่มี<');
});

it('อีเมลในข้อมูลผู้จองตัดบรรทัดหลัง @ ก่อน (ไม่ตัดกลางคำ) ทั้งอีเมลสั้นและยาว', function (string $email, string $html) {
    smAtSummary()->call('edit', 'booker')->call('next')->set('contactEmail', $email)->call('backToSummary')
        ->assertSet('step', 5)
        // แถวอีเมล wrap ได้ และค่ากว้างตามเนื้อหา (flex-auto): ไม่พอข้างป้ายก็ขึ้นบรรทัดใหม่ทั้งค่า (ตรวจในเบราว์เซอร์จริงแล้ว)
        ->assertSeeHtml('<div class="flex gap-3 px-4 py-2.5 flex-wrap gap-y-0.5">')
        ->assertSeeHtml('<dd class="min-w-0 break-words font-semibold flex-auto" data-email>'.$html.'</dd>');
})->with([
    'อีเมลปกติ' => ['somchai@example.com', 'somchai@<wbr>example.com'],
    'อีเมลยาว' => ['somchai.jaidee.family.trip2026@koh-kood-resort-and-spa.example.co.th',
        'somchai.jaidee.family.trip2026@<wbr>koh-kood-resort-and-spa.example.co.th'],
    'ตัวอักษรพิเศษถูก escape' => ["o'brien+ferry@example.com", 'o&#039;brien+ferry@<wbr>example.com'],
]);

it('ลิงก์ "แก้ไข" ทุกหมวดมีพื้นที่กดสูงอย่างน้อย 44px (min-h-11)', function () {
    preg_match_all('/<button type="button" wire:click="edit\(\'(\w+)\'\)" class="([^"]*)"/', smAtSummary('round')->html(), $m, PREG_SET_ORDER);
    expect(array_column($m, 1))->toBe(['trips', 'booker', 'passengers', 'stay']);
    foreach ($m as [, $section, $class]) {
        expect(explode(' ', $class))->toContain('min-h-11', 'min-w-11');
    }
});

it('การ์ดราคาตัดขอบมน (overflow-hidden) และสียอดรวมคงเดิม', function () {
    $html = smAtSummary()->html();
    expect($html)->toMatch('/<div class="[^"]*overflow-hidden[^"]*" data-price-card>/')
        ->toMatch('/data-total="\d+">\s*<span>ยอดรวมทั้งหมด<\/span><span class="text-title text-danger">/');
});

it('เอากล่องส้มชั่วคราวออก แจ้งเรื่องกันที่นั่งด้วยกล่องแจ้งเตือน พร้อมเวลาชำระตาม ferry.hold_minutes', function () {
    config(['ferry.hold_minutes' => 45]);
    smAtSummary()->assertDontSee('ขั้นถัดไปของการพัฒนา')
        ->assertSee('ที่นั่งจะถูกกันไว้เมื่อกดชำระเงิน และต้องชำระภายใน 45 นาที')
        ->assertSeeHtml('data-hold-notice');
    expect(smAlertVariant(smAtSummary()->html(), 'ที่นั่งจะถูกกันไว้เมื่อกดชำระเงิน'))->toBe('info');
});

/** variant ของกล่อง x-ui.alert ที่มีข้อความนี้ (กล่องที่เปิดก่อนข้อความใกล้ที่สุด) */
function smAlertVariant(string $html, string $text): ?string
{
    $at = mb_strpos($html, $text);
    if ($at === false) {
        return null;
    }
    preg_match_all('/<div role="(?:alert|status)" data-variant="(\w+)"/', mb_substr($html, 0, $at), $m);

    return $m[1] ? end($m[1]) : null;
}

// ---------- 6.1 สีของกล่องแจ้งเตือนตามความหมาย: info / warning (ส้ม) / danger (แดง) ----------

it('หมดเวลา: กล่องหมดเวลาและข้อความแจ้งตอนกดชำระเงินเป็น warning', function () {
    $c = smAtSummary();
    $this->travel(6)->minutes();
    $html = $c->call('pay')->html();
    expect(smAlertVariant($html, 'หมดเวลากดชำระเงินแล้ว'))->toBe('warning')
        ->and(smAlertVariant($html, 'ที่นั่งยังไม่ได้ถูกกันไว้'))->toBe('warning')
        ->and($html)->toContain('bg-orange-50');
});

it('ราคาเปลี่ยน (ทั้งตอนชำระเงินและตอนต่อเวลา) เป็น warning', function () {
    $c = smAtSummary();
    smOutTrip()->update(['price' => smOutTrip()->price + 100]);
    expect(smAlertVariant($c->call('pay')->html(), 'ราคาเปลี่ยนจาก'))->toBe('warning');

    $c = smAtSummary();
    $this->travel(6)->minutes();
    smOutTrip()->update(['price' => smOutTrip()->price + 100]);
    expect(smAlertVariant($c->call('extend')->html(), 'ราคาเปลี่ยนจาก'))->toBe('warning');
});

it('ข้อมูลเปลี่ยนหลังตรวจสอบเป็น warning ส่วนจองไม่สำเร็จเป็น danger', function () {
    expect(smAlertVariant(smAtSummary()->set('contactName', 'คนอื่น')->call('pay')->html(), 'ข้อมูลการจองมีการเปลี่ยนแปลง'))->toBe('warning');

    $c = smAtSummary();
    $this->partialMock(BookingService::class)->shouldReceive('create')->andThrow(new BookingException('จำนวนเด็กมากกว่าจำนวนผู้โดยสาร'));
    expect(smAlertVariant($c->call('pay')->html(), 'จองไม่สำเร็จ'))->toBe('danger');
});

it('ที่นั่งไม่พอและ error ของฟอร์มยังเป็น danger (แดงเดิม)', function () {
    $html = smAtSummary()->call('edit', 'booker')->call('next')->set('arrivalBy', null)->call('next')->html();
    expect(smAlertVariant($html, 'กรุณาเลือกว่าเดินทางมาท่าเรือโดยอะไร'))->toBe('danger');

    $c = smAtSummary();
    smOutTrip()->update(['seats_taken' => smOutTrip()->capacity - 1]);
    expect(smAlertVariant($c->call('pay')->html(), 'ที่นั่งไม่พอ: รอบ'))->toBe('danger');
});

// ---------- A7 BookingService ปฏิเสธการจอง: ข้อความไทยในหน้า ไม่ใช่ 500 ----------

it('BookingService ปฏิเสธเรื่องที่นั่งของขาใด: แจ้งข้อความไทยแล้วพาไปเลือกรอบของขานั้นใหม่ ข้อมูลไม่หาย', function (string $direction, int $step, string $cleared) {
    $c = smAtSummary('round');
    $this->partialMock(BookingService::class)->shouldReceive('create')
        ->andThrow(new BookingException('รอบเรือที่นั่งไม่เพียงพอหรือปิดจองแล้ว กรุณาเลือกรอบใหม่', $direction));

    $c->call('pay')->assertNoRedirect()->assertSet('step', $step)->assertSet($cleared, null)
        ->assertSee('รอบเรือที่นั่งไม่เพียงพอหรือปิดจองแล้ว')->assertSeeHtml('role="alert"')
        ->assertSet('contactName', 'สมชาย ใจดี')->assertSet('childAges', [8]);
    expect(Booking::count())->toBe(0);
})->with([['outbound', 2, 'outTripId'], ['return', 3, 'retTripId']]);

it('BookingService ปฏิเสธเรื่องอื่น: อยู่หน้าสรุป แสดงข้อความไทยในกล่องแจ้งเตือน', function () {
    $c = smAtSummary();
    $this->partialMock(BookingService::class)->shouldReceive('create')->andThrow(new BookingException('จำนวนเด็กมากกว่าจำนวนผู้โดยสาร'));

    $c->call('pay')->assertNoRedirect()->assertSet('step', 5)
        ->assertSee('จองไม่สำเร็จ')->assertSee('จำนวนเด็กมากกว่าจำนวนผู้โดยสาร')->assertSeeHtml('role="alert"');
    expect(Booking::count())->toBe(0);
});

it('เข้าหน้าสรุปจากหน้าย่อย 6/6 ตรวจข้อมูลทุกหน้าซ้ำ ข้อมูลที่ถูกแก้ให้ผิดจะถูกพากลับไปแก้', function () {
    smAtSummary()->call('back')->set('contactEmail', 'not-an-email')->call('next')
        ->assertSet('step', 4)->assertSet('sub', 2)->assertHasErrors('contactEmail');
});

// ---------- 6.2 (1) กดซ้ำ / สองแท็บ ตอนที่นั่งเหลือน้อย: การจองของตัวเองต้องไม่ทำให้ขึ้นว่าเต็ม ----------

/** ให้รอบขาไปเหลือที่นั่งตามจำนวนที่กำหนด (การจองในเทสต์คือ 3 คน) */
function smSeatsLeft(int $left): Trip
{
    $trip = smOutTrip();
    $trip->update(['seats_taken' => $trip->capacity - $left]);

    return $trip->fresh();
}

it('สองแท็บที่ที่นั่งเหลือน้อย: แท็บที่สองพาไปการจองเดิม ไม่ใช่ขึ้นว่าเต็มหรือที่นั่งไม่พอ', function (int $left) {
    $trip = smSeatsLeft($left);
    $tab1 = smAtSummary();
    $tab2 = smAtSummary();
    $tab1->call('pay');

    $tab2->call('pay')->assertRedirect(route('booking.show', Booking::sole()->access_token))
        ->assertSet('outTripId', $trip->id)->assertSet('notice', null)->assertHasNoErrors();
    expect(Booking::count())->toBe(1)->and($trip->fresh()->seats_taken)->toBe($trip->seats_taken + 3);
})->with(['เต็มพอดีหลังจอง' => 3, 'เหลือไม่พอสำหรับอีกชุด' => 5]);

it('คำตอบแรกหายแล้วกดซ้ำหลังหมดเวลากดชำระเงิน: ยังพาไปการจองเดิม', function () {
    smSeatsLeft(3);
    $tab1 = smAtSummary();
    $tab2 = smAtSummary();
    $tab1->call('pay');
    $this->travel(config('ferry.payment_window_minutes') + 1)->minutes();

    $tab2->call('pay')->assertRedirect(route('booking.show', Booking::sole()->access_token));
    expect(Booking::count())->toBe(1);
});

it('อีกคำขอสร้างการจองเสร็จระหว่างที่คำขอนี้กำลังตรวจที่นั่ง: พาไปการจองนั้น ไม่ส่งไปเลือกรอบใหม่', function () {
    $trip = smSeatsLeft(3);
    $c = smAtSummary();
    // จำลองคำขอคู่ขนาน: ทันทีที่คำขอนี้เริ่มอ่านรอบเรือ (หลังหาการจองเดิมแล้วไม่พบ) อีกคำขอของ key เดียวกันจองสำเร็จ
    $done = false;
    DB::listen(function ($query) use (&$done, $c, $trip) {
        if ($done || ! str_contains($query->sql, 'from "trips"')) {
            return;
        }
        $done = true;
        app(BookingService::class)->create([
            'outbound_trip_id' => $trip->id, 'return_trip_id' => null, 'passengers' => 3,
            'contact_name' => 'สมชาย ใจดี', 'contact_phone' => '0812345678', 'contact_email' => 'somchai@example.com',
            'idempotency_key' => hash('sha256', session()->getId().'|'.$c->get('confirmedHash')),
        ]);
    });

    $c->call('pay')->assertRedirect(route('booking.show', Booking::sole()->access_token));
    expect($done)->toBeTrue()->and(Booking::count())->toBe(1);
});

it('ข้อมูลถูกเปลี่ยนหลังตรวจสอบ: ไม่พาไปการจองเดิม แม้เคยจองด้วยข้อมูลก่อนเปลี่ยน', function () {
    $tab1 = smAtSummary();
    $tab2 = smAtSummary();
    $tab1->call('pay');

    $tab2->set('contactName', 'คนอื่น')->call('pay')->assertNoRedirect()->assertSee('ข้อมูลการจองมีการเปลี่ยนแปลง');
    expect(Booking::count())->toBe(1);
});

// ---------- 6.2 (2) แจ้งโอนแล้ว (submitted) ถือว่าการจองยังใช้ได้ แม้เลยเวลากันที่นั่ง ----------

it('แนบสลิปแล้วและเลยเวลากันที่นั่ง: กดชำระด้วยข้อมูลเดิมพาไปการจองเดิม ไม่จองซ้ำและไม่กันที่นั่งซ้ำ', function () {
    Storage::fake('local');
    $trip = smOutTrip();
    smAtSummary()->call('pay');
    $old = Booking::sole();
    app(BookingService::class)->submitPayment($old, $old->total_amount, now(), UploadedFile::fake()->image('slip.jpg'));
    $this->travel(config('ferry.hold_minutes') + 1)->minutes();

    smAtSummary()->call('pay')->assertRedirect(route('booking.show', $old->access_token));

    expect(Booking::count())->toBe(1)->and($old->fresh()->payment_status)->toBe('submitted')
        ->and($trip->fresh()->seats_taken)->toBe($trip->seats_taken + 3);
});

// ---------- 6.2 (3) ราคาเปลี่ยนระหว่างการตรวจของ wizard กับธุรกรรมจอง ----------

/** แก้ราคาขาไปครั้งเดียว ในจังหวะก่อนเริ่มธุรกรรมจอง (หลัง wizard เทียบราคาผ่านแล้ว) เหมือนแอดมินแก้ราคาพอดี */
function smRaisePriceBeforeTransaction(int $by): void
{
    $done = false;
    DB::connection()->beforeStartingTransaction(function () use (&$done, $by) {
        if (! $done) {
            $done = true;
            smOutTrip()->update(['price' => smOutTrip()->price + $by]);
        }
    });
}

it('service: ยอดในธุรกรรมไม่ตรงกับยอดที่ลูกค้ายืนยัน โยน PriceChangedException ไม่จอง ไม่กันที่นั่ง ไม่กินเลขจอง', function () {
    $c = smAtSummary();
    $shown = $c->get('shownTotal');
    $data = [
        'outbound_trip_id' => smOutTrip()->id, 'passengers' => 3, 'child_ages' => [8], 'expected_total' => $shown,
        'contact_name' => 'สมชาย ใจดี', 'contact_phone' => '0812345678', 'contact_email' => 'somchai@example.com',
        'idempotency_key' => 'price-test',
    ];
    $seats = smOutTrip()->seats_taken;
    smOutTrip()->update(['price' => smOutTrip()->price + 100]);

    expect(fn () => app(BookingService::class)->create($data))->toThrow(PriceChangedException::class);
    expect(Booking::count())->toBe(0)->and(smOutTrip()->seats_taken)->toBe($seats);

    $b = app(BookingService::class)->create(['expected_total' => $shown + 300] + $data);
    expect($b->total_amount)->toBe($shown + 300)->and($b->reference)->toEndWith('0001');
});

it('ราคาเปลี่ยนหลัง wizard เทียบแล้วแต่ก่อนธุรกรรม: ไม่สร้างการจอง แจ้งราคาใหม่แบบ warning กดอีกครั้งจึงจอง', function () {
    $c = smAtSummary();
    $old = $c->get('shownTotal');
    $seats = smOutTrip()->seats_taken;
    $this->travel(2)->minutes();
    smRaisePriceBeforeTransaction(100);

    $c->call('pay')->assertNoRedirect()->assertSet('step', 5)->assertSet('shownTotal', $old + 300)
        ->assertSet('summaryStartedAt', now()->getTimestamp())
        ->assertSee('ราคาเปลี่ยนจาก '.number_format($old).' บาท เป็น '.number_format($old + 300).' บาท');
    expect(smAlertVariant($c->html(), 'ราคาเปลี่ยนจาก'))->toBe('warning')
        ->and(Booking::count())->toBe(0)->and(smOutTrip()->seats_taken)->toBe($seats);

    $c->call('pay');
    expect(Booking::sole()->total_amount)->toBe($old + 300);
});

// ---------- 6.2 (4) คำขอ key เดียวกันที่มาพร้อมกัน: ต้องได้การจองเดิม ไม่ใช่ error ที่นั่งไม่พอ ----------

it('service: คำขอคู่ขนานของ key เดียวกันจองไปก่อนจนที่นั่งเต็ม: คืนการจองนั้น ไม่โยน error ที่นั่งไม่พอ', function () {
    $trip = smSeatsLeft(3);
    $data = [
        'outbound_trip_id' => $trip->id, 'passengers' => 3,
        'contact_name' => 'สมชาย ใจดี', 'contact_phone' => '0812345678', 'contact_email' => 'somchai@example.com',
        'idempotency_key' => 'concurrent-test',
    ];
    // คำขอแรกสำเร็จหลังคำขอที่สองเช็ก key แล้วไม่พบ แต่ก่อนคำขอที่สองเริ่มธุรกรรม
    $first = null;
    $done = false;
    DB::connection()->beforeStartingTransaction(function () use (&$first, &$done, $data) {
        if (! $done) {
            $done = true;
            $first = app(BookingService::class)->create($data);
        }
    });

    $second = app(BookingService::class)->create($data);

    expect($second->id)->toBe($first->id)->and(Booking::count())->toBe(1)
        ->and($trip->fresh()->seats_taken)->toBe($trip->seats_taken + 3);
});

it('service: ที่นั่งไม่พอโดยไม่มีการจองของ key นี้ ยังโยน BookingException ตามเดิม', function () {
    $trip = smSeatsLeft(2);

    expect(fn () => app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 3,
        'contact_name' => 'สมชาย ใจดี', 'contact_phone' => '0812345678', 'contact_email' => 'somchai@example.com',
        'idempotency_key' => 'no-existing',
    ]))->toThrow(BookingException::class, 'ที่นั่งไม่เพียงพอ');
});

// ---------- 6.2 (5) เหตุที่ล้างรอบขากลับต้องหายเมื่อไม่จริงแล้ว ----------

/** ไป-กลับวันเดียว แล้วแก้ขาไปเป็น 14:00 จนชนกับขากลับ 13:00 (ขากลับถูกล้างพร้อมเหตุผล) */
function smClashed()
{
    return smSameDayRound()->call('edit', 'trips')
        ->call('pickOutbound', smTrip('ท่าเรือตราด', 'ท่าเรือเกาะกูด', '2026-12-06 14:00:00')->id)
        ->assertSet('retTripId', null)->assertNotSet('retResetReason', null);
}

it('เปลี่ยนขาไปกลับเป็นรอบที่ทันขากลับเดิม: ข้อความเหตุผลเดิมหายไป', function () {
    $c = smClashed()->call('pickOutbound', smOutTrip()->id)->assertSet('retResetReason', null);

    $c->call('next')->assertSet('step', 3)->call('next')->assertHasErrors('retTripId')
        ->assertSee('กรุณาเลือกรอบเรือขากลับ')->assertDontSee('รอบขากลับเดิม');
});

it('ขาไปรอบใหม่ยังไม่ทันขากลับเดิม: ข้อความเหตุผลยังอยู่', function () {
    smClashed()->call('pickOutbound', smTrip('ท่าเรือตราด', 'ท่าเรือเกาะกูด', '2026-12-06 14:00:00')->id)
        ->call('next')->call('next')->assertSee('รอบขากลับเดิม (13:00 น.)');
});

it('เปลี่ยนเส้นทางขากลับ: ข้อความเหตุผลของรอบขากลับเดิมหายไป', function () {
    $c = smClashed()->call('back');
    $options = app(WizardOptions::class);
    $other = $options->returnIslands()->first(fn ($i) => $i->id !== $c->get('retIslandId'));

    $c->assertSet('step', 1)->set('retIslandId', $other->id)->assertSet('retResetReason', null);
});

it('เหตุผลเรื่องวันกลับเลื่อนตามวันไปยังคงอยู่หลังเลือกรอบขาไปของวันใหม่', function () {
    smAtSummary('round')->call('edit', 'trips')->set('outDate', '2026-12-08')
        ->call('pickOutbound', smTrip('ท่าเรือตราด', 'ท่าเรือเกาะกูด', '2026-12-08 11:00:00')->id)
        ->assertNotSet('retResetReason', null);
});

// ---------- 6.2 (6) ถูกส่งกลับจากการกดชำระเงิน/ต่อเวลา มีปุ่มกลับไปหน้าสรุป ----------

function smOtherOutTrip(): Trip
{
    return smTrip('ท่าเรือตราด', 'ท่าเรือเกาะกูด', '2026-12-06 14:00:00');
}

it('ที่นั่งไม่พอตอนกดชำระเงินหรือต่อเวลา: เลือกรอบใหม่แล้วกดกลับไปหน้าสรุปได้เลย', function (string $action) {
    $c = smAtSummary();
    if ($action === 'extend') {
        $this->travel(6)->minutes();
    }
    smOutTrip()->update(['seats_taken' => smOutTrip()->capacity - 1]);

    $c->call($action)->assertSet('step', 2)->assertSeeHtml('wire:click="backToSummary"')
        ->call('pickOutbound', smOtherOutTrip()->id)->call('backToSummary')
        ->assertHasNoErrors()->assertSet('step', 5)->assertSet('editing', false)->assertSet('summaryStartedAt', now()->getTimestamp());
    $c->call('pay');
    expect(Booking::sole()->legs->first()->trip_id)->toBe(smOtherOutTrip()->id);
})->with(['pay', 'extend']);

it('ข้อมูลไม่ผ่านตอนกดชำระเงิน: มีปุ่มกลับไปหน้าสรุป', function () {
    smAtSummary()->set('contactEmail', 'not-an-email')->call('pay')
        ->assertSet('step', 4)->assertSet('sub', 2)->assertSeeHtml('wire:click="backToSummary"')
        ->set('contactEmail', 'new@example.com')->call('backToSummary')->assertSet('step', 5);
});

it('BookingService ปฏิเสธเรื่องที่นั่งในธุรกรรม: ถูกส่งไปเลือกรอบพร้อมปุ่มกลับไปหน้าสรุป', function () {
    $c = smAtSummary();
    $done = false;
    DB::connection()->beforeStartingTransaction(function () use (&$done) {
        if (! $done) {
            $done = true;
            smSeatsLeft(1);
        }
    });

    $c->call('pay')->assertSet('step', 2)->assertSet('outTripId', null)->assertSeeHtml('wire:click="backToSummary"');
    expect(Booking::count())->toBe(0);
});

it('ถูกส่งกลับแล้วกดกลับไปหน้าสรุปโดยยังไม่แก้: ตรวจครบเหมือนเดิม ไม่ข้ามเข้าหน้าสรุป', function () {
    $c = smAtSummary();
    smOutTrip()->update(['seats_taken' => smOutTrip()->capacity - 1]);

    $c->call('pay')->call('backToSummary')->assertSet('step', 2)->assertHasErrors('outTripId')->assertSet('editing', true);
    expect(Booking::count())->toBe(0);
});

// ---------- 6.3 ต่อเวลา และทางอื่นที่ตรวจที่นั่ง: การจองของลูกค้าเองต้องไม่ทำให้ขึ้นว่าที่นั่งไม่พอ ----------

it('ต่อเวลาหลังจองสำเร็จจากอีกแท็บ: พาไปการจองเดิม ไม่ขึ้นว่าที่นั่งไม่พอ ไม่สร้างใบที่สอง', function (int $left) {
    $trip = smSeatsLeft($left);
    $tab1 = smAtSummary();
    $tab2 = smAtSummary();
    $tab1->call('pay');
    $this->travel(config('ferry.payment_window_minutes') + 1)->minutes();

    $tab2->call('extend')->assertRedirect(route('booking.show', Booking::sole()->access_token))
        ->assertSet('outTripId', $trip->id)->assertSet('notice', null)->assertHasNoErrors();
    expect(Booking::count())->toBe(1)->and($trip->fresh()->seats_taken)->toBe($trip->seats_taken + 3);
})->with(['เต็มพอดีหลังจอง' => 3, 'เหลือไม่พอสำหรับอีกชุด' => 5]);

it('ต่อเวลาหลังแนบสลิปแล้วและเลยเวลากันที่นั่ง: พาไปการจองเดิม', function () {
    Storage::fake('local');
    smSeatsLeft(3);
    $tab1 = smAtSummary();
    $tab2 = smAtSummary();
    $tab1->call('pay');
    $old = Booking::sole();
    app(BookingService::class)->submitPayment($old, $old->total_amount, now(), UploadedFile::fake()->image('slip.jpg'));
    $this->travel(config('ferry.hold_minutes') + 1)->minutes();

    $tab2->call('extend')->assertRedirect(route('booking.show', $old->access_token));
    expect(Booking::count())->toBe(1);
});

it('ต่อเวลาขณะที่อีกคำขอจองเสร็จระหว่างตรวจที่นั่ง: พาไปการจองนั้น', function () {
    $trip = smSeatsLeft(3);
    $c = smAtSummary();
    $this->travel(6)->minutes();
    $done = false;
    DB::listen(function ($query) use (&$done, $c, $trip) {
        if ($done || ! str_contains($query->sql, 'from "trips"')) {
            return;
        }
        $done = true;
        app(BookingService::class)->create([
            'outbound_trip_id' => $trip->id, 'return_trip_id' => null, 'passengers' => 3,
            'contact_name' => 'สมชาย ใจดี', 'contact_phone' => '0812345678', 'contact_email' => 'somchai@example.com',
            'idempotency_key' => hash('sha256', session()->getId().'|'.$c->get('confirmedHash')),
        ]);
    });

    $c->call('extend')->assertRedirect(route('booking.show', Booking::sole()->access_token))->assertSet('notice', null);
    expect($done)->toBeTrue()->and(Booking::count())->toBe(1);
});

it('ต่อเวลาหลังแก้ข้อมูล: ไม่พาไปการจองเดิม ตรวจที่นั่งตามปกติ', function () {
    smSeatsLeft(3);
    $tab1 = smAtSummary();
    $tab2 = smAtSummary();
    $tab1->call('pay');

    $tab2->set('contactName', 'คนอื่น')->call('extend')->assertNoRedirect()->assertSet('step', 2);
    expect(Booking::count())->toBe(1);
});

/** สองแท็บที่หน้าสรุปบนที่นั่งสุดท้าย แท็บแรกจองไปแล้ว คืนแท็บที่สอง */
function smStaleSecondTab(string $type = 'oneway')
{
    smSeatsLeft(3);
    $tab1 = smAtSummary($type);
    $tab2 = smAtSummary($type);
    $tab1->call('pay');

    return $tab2;
}

function smAssertSentToOnlyBooking($c): void
{
    $c->assertRedirect(route('booking.show', Booking::sole()->access_token))->assertSet('notice', null)->assertHasNoErrors();
    expect(Booking::count())->toBe(1);
}

it('แก้ไขแล้วกลับไปหน้าสรุปโดยไม่เปลี่ยนข้อมูล: พาไปการจองเดิม', function (string $section) {
    smAssertSentToOnlyBooking(smStaleSecondTab()->call('edit', $section)->call('backToSummary'));
})->with(['trips', 'booker', 'passengers', 'stay']);

it('ย้อนกลับจากหน้าสรุปแล้วกดตรวจสอบข้อมูลอีกครั้ง (6/6): พาไปการจองเดิม', function () {
    smAssertSentToOnlyBooking(smStaleSecondTab()->call('back')->call('next'));
});

it('แก้ไขหมวดผู้โดยสารแล้วกดถัดไป (3/6) โดยไม่เปลี่ยนข้อมูล: พาไปการจองเดิม', function () {
    smAssertSentToOnlyBooking(smStaleSecondTab()->call('edit', 'passengers')->call('next'));
});

it('แก้ไขเที่ยวเรือแล้วกดถัดไปที่ขาไปโดยไม่เปลี่ยนรอบ: พาไปการจองเดิม', function () {
    smAssertSentToOnlyBooking(smStaleSecondTab()->call('edit', 'trips')->call('next'));
});

it('ไป-กลับ ที่นั่งขากลับถูกการจองตัวเองกินหมด กดถัดไปที่ขากลับ: พาไปการจองเดิม', function () {
    smRetTrip()->update(['seats_taken' => smRetTrip()->capacity - 3]);
    $tab1 = smAtSummary('round');
    $tab2 = smAtSummary('round');
    $tab1->call('pay');

    smAssertSentToOnlyBooking($tab2->call('edit', 'trips')->call('next')->assertSet('step', 3)->assertNoRedirect()->call('next'));
});

it('หน้าเลือกรอบที่ค้างอยู่ กดรอบเดิมซ้ำหลังจองจากอีกแท็บ: พาไปการจองเดิม', function () {
    smAssertSentToOnlyBooking(smStaleSecondTab()->call('edit', 'trips')->call('pickOutbound', smOutTrip()->id));
});

it('ไป-กลับ กดรอบขากลับเดิมซ้ำหลังจองจากอีกแท็บ: พาไปการจองเดิม', function () {
    smRetTrip()->update(['seats_taken' => smRetTrip()->capacity - 3]);
    $tab1 = smAtSummary('round');
    $tab2 = smAtSummary('round');
    $tab1->call('pay');

    smAssertSentToOnlyBooking($tab2->call('edit', 'trips')->call('next')->call('pickReturn', smRetTrip()->id));
});

it('เปลี่ยนข้อมูลระหว่างแก้แล้วที่นั่งไม่พอ: ไม่พาไปการจองเดิม แจ้งที่นั่งไม่พอตามเดิม', function () {
    smStaleSecondTab()->call('edit', 'passengers')->set('totalPax', 4)->set('childAges', [8, 9])->call('backToSummary')
        ->assertNoRedirect()->assertSet('step', 2)->assertSet('outTripId', null);
    expect(Booking::count())->toBe(1);
});

it('กดรอบอื่นที่เต็มหลังจองจากอีกแท็บ: ไม่พาไปการจองเดิม', function () {
    $tab2 = smStaleSecondTab();
    smOtherOutTrip()->update(['seats_taken' => smOtherOutTrip()->capacity]);

    $tab2->call('edit', 'trips')->call('pickOutbound', smOtherOutTrip()->id)->assertNoRedirect()->assertHasErrors('outTripId');
});

it('ที่นั่งยังเหลือเยอะ: กลับไปหน้าสรุปหลังจองจากอีกแท็บยังเข้าหน้าสรุปตามเดิม', function () {
    $tab1 = smAtSummary();
    $tab2 = smAtSummary();
    $tab1->call('pay');

    $tab2->call('edit', 'stay')->call('backToSummary')->assertNoRedirect()->assertSet('step', 5);
});
