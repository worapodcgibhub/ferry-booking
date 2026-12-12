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
 * Wizard ขั้นที่ 2 "ข้อมูลผู้จอง" (ฟอร์มเดียว ตรวจครั้งเดียวตอนกดถัดไป)
 * ข้อมูลจาก DatabaseSeeder บน SQLite :memory: เวลาไทย 5 ธ.ค. 2026 09:00 น.
 */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

function bkRoute(string $from, string $to): Route
{
    return Route::where('origin_port_id', Port::where('name', $from)->value('id'))
        ->where('destination_port_id', Port::where('name', $to)->value('id'))->firstOrFail();
}

function bkTrip(Route $route, string $at): Trip
{
    return Trip::where('route_id', $route->id)->where('departs_at', Carbon::parse($at)->format('Y-m-d H:i:s'))->firstOrFail();
}

function bkOutTrip(): Trip
{
    return bkTrip(bkRoute('ท่าเรือตราด', 'ท่าเรือเกาะกูด'), '2026-12-06 11:00');
}

function bkRetTrip(): Trip
{
    return bkTrip(bkRoute('ท่าเรือเกาะกูด', 'ท่าเรือตราด'), '2026-12-07 13:00');
}

/** ไปถึงขั้นข้อมูลผู้จอง (เที่ยวเดียว: ขาไป 6 ธ.ค. 11:00; ไป-กลับ: กลับ 7 ธ.ค. 13:00) */
function bkAtBooker(string $type = 'oneway', array $pax = [])
{
    // จำนวนคน/อายุเด็กมาจาก query ของหน้าแรกเท่านั้น (ค่าเริ่มต้น: ผู้ใหญ่ 1 คน)
    $c = Livewire::withQueryParams($pax)->test(Wizard::class)->set('tripType', $type)->assertSet('step', 1)
        ->set('outDate', '2026-12-06')->call('pickOutbound', bkOutTrip()->id);
    if ($type === 'round') {
        $c->set('retDate', '2026-12-07')->call('pickReturn', bkRetTrip()->id);
    }

    return $c->call('next')->assertHasNoErrors()->assertSet('step', 2);
}

/** กรอกฟอร์มผู้จองทุกช่องด้วยค่าที่ถูกต้อง ($override ทับบางช่อง) ยังไม่กดถัดไป */
function bkFill($c, array $override = [])
{
    $values = array_merge([
        'contactName' => '  สมชาย ใจดี ', 'contactPhone' => '081-234-5678', 'emergencyPhone' => '+66 89 765 4321',
        'contactEmail' => ' Somchai@Example.COM ', 'arrivalBy' => 'plane',
        'pet' => 'yes',
        'dropoffPlace' => 'บ้านริมหาด รีสอร์ต', 'pickupPlace' => 'บ้านริมหาด รีสอร์ต',
    ], $override);
    foreach ($values as $field => $value) {
        $c->set($field, $value);
    }

    return $c;
}

/** กรอกครบแล้วกดตรวจสอบข้อมูลครั้งเดียว: ถึงหน้าสรุป */
function bkToSummary($c, array $override = [])
{
    return bkFill($c, $override)->call('next')->assertHasNoErrors()->assertSet('step', 3);
}

// ---------- หัวข้อและป้ายขั้น ----------

it('ขั้นที่ 2 เป็นฟอร์มเดียว: หัวข้อ "ข้อมูลผู้จอง" ป้าย 2/4 ทุกกรณี ครบทุกหมวดในหน้าเดียว ปุ่มตรวจสอบข้อมูล', function () {
    foreach (['oneway', 'round'] as $type) {
        $c = bkAtBooker($type)->assertSee('ข้อมูลผู้จอง')->assertDontSee('ข้อมูลผู้โดยสาร')
            ->assertSeeHtml('data-step="2"')->assertSee('2/4')->assertDontSee('จาก 6')
            ->assertSeeHtml('data-booker-form')->assertSee('ตรวจสอบข้อมูล')
            ->assertSee('ผู้จองและเบอร์ติดต่อ')->assertSee('อีเมลและการเดินทางมาท่าเรือ')->assertSee('จำนวนผู้โดยสาร')
            ->assertSee('สัตว์เลี้ยง')->assertSee('ที่พักบนเกาะ')
            ->assertSeeHtml('placeholder="08X-XXX-XXXX"')->assertSee('กรุณาใส่อีเมลที่ใช้งานได้จริง')
            ->assertSee('ขับรถ')->assertSee('เครื่องบิน')->assertSee('รถทัวร์')
            ->assertSee('กรณีพักที่เดียว ใส่ชื่อที่พักเหมือนกัน')
            // ผู้โดยสาร: ข้อความอ่านอย่างเดียว ไม่มี stepper และไม่มีช่องอายุเด็ก
            ->assertSeeHtml('data-booker-passengers')->assertSeeHtml('data-edit-passengers')
            ->assertDontSee('ผู้โดยสารรวม')->assertDontSeeHtml('name="childAges.0"')->assertDontSeeHtml('wire:model.live="adults"');
        expect($c->html())->toContain('data-booker-section="5"')->not->toContain('data-booker-section="6"');
    }
});

// ---------- ตรวจครั้งเดียวตอนกดถัดไป ----------

it('ฟอร์มว่าง: error ภาษาไทยครบทุกช่องที่บังคับพร้อมกัน ไม่ไปต่อ และสั่งเลื่อนไปช่องแรกที่ผิด', function () {
    bkAtBooker()->call('next')
        ->assertHasErrors(['contactName', 'contactPhone', 'emergencyPhone', 'contactEmail', 'arrivalBy'])
        ->assertHasNoErrors(['pet', 'dropoffPlace', 'pickupPlace'])
        ->assertSet('step', 2)->assertDispatched('scroll-to-error')
        ->assertSee('กรุณากรอกชื่อผู้จอง')->assertSee('กรุณากรอกเบอร์โทรหลัก')->assertSee('กรุณากรอกเบอร์ฉุกเฉิน')
        ->assertSee('กรุณากรอกอีเมล')->assertSee('กรุณาเลือกว่าเดินทางมาท่าเรือโดยอะไร');
});

it('ว่างทุกช่อง: มี error ครบทุกช่องบังคับ (ชื่อ เบอร์หลัก เบอร์ฉุกเฉิน อีเมล มาท่าเรือโดย) และเห็นข้อความครบในหน้า ส่วนที่พักไม่มี error', function () {
    $html = bkAtBooker()->call('next')->assertSet('step', 2)
        ->assertHasErrors(['contactName', 'contactPhone', 'emergencyPhone', 'contactEmail', 'arrivalBy'])
        ->assertHasNoErrors(['dropoffPlace', 'pickupPlace', 'pet', 'childAges.0'])->html();

    // ข้อความ error อยู่ติดช่องของตัวเองในหน้า (ไม่ใช่แค่ใน error bag) และช่องที่ผิดมี aria-invalid
    foreach (['f-contactName', 'f-contactPhone', 'f-emergencyPhone', 'f-contactEmail'] as $id) {
        expect($html)->toContain('id="'.$id.'-error"')->and($html)->toMatch('/id="'.$id.'"[^>]*aria-invalid="true"/s');
    }
    expect($html)->toContain('data-field-error')->and($html)->not->toContain('id="f-dropoffPlace-error"')->not->toContain('id="f-pickupPlace-error"');
});

it('ว่างทุกช่อง ผ่านคำขอ Livewire จริง (HTTP) ที่ส่งค่าว่างมาด้วย: error ครบทุกช่องบังคับ', function () {
    $html = $this->get(reserveUrl())->assertOk()->getContent();
    expect(preg_match('/wire:snapshot="([^"]+)"/', $html, $m))->toBe(1);
    $trip = Trip::where('route_id', bkRoute('ท่าเรือตราด', 'ท่าเรือเกาะกูด')->id)->where('departs_at', '>', now())
        ->whereDate('departs_at', today()->toDateString())->orderBy('departs_at')->firstOrFail();

    $post = fn (string $snapshot, array $calls, array $updates = []) => $this->withSession(['_token' => 'bk'])->postJson(app('livewire')->getUpdateUri(), [
        '_token' => 'bk',
        'components' => [[
            'snapshot' => $snapshot, 'updates' => (object) $updates,
            'calls' => array_map(fn ($c) => ['path' => '', 'method' => $c[0], 'params' => $c[1]], $calls),
        ]],
    ], ['X-Livewire' => 'true'])->assertOk()->json('components.0');

    $first = $post(htmlspecialchars_decode($m[1], ENT_QUOTES), [['pickOutbound', [$trip->id]], ['next', []]]);
    // เบราว์เซอร์ส่งช่องข้อความที่ว่างมาเป็น "" ได้ ต้องไม่ทำให้ error หายหรือที่พักผิด
    $second = $post($first['snapshot'], [['next', []]], [
        'contactName' => '', 'contactPhone' => '', 'emergencyPhone' => '', 'contactEmail' => '', 'dropoffPlace' => '', 'pickupPlace' => '',
    ]);
    $data = json_decode($second['snapshot'], true);

    expect($data['data']['step'])->toBe(2)
        ->and(array_keys($data['memo']['errors']))->toEqualCanonicalizing(['contactName', 'contactPhone', 'emergencyPhone', 'contactEmail', 'arrivalBy']);
    foreach (['กรุณากรอกชื่อผู้จอง', 'กรุณากรอกเบอร์โทรหลัก', 'กรุณากรอกเบอร์ฉุกเฉิน', 'กรุณากรอกอีเมล', 'กรุณาเลือกว่าเดินทางมาท่าเรือโดยอะไร'] as $text) {
        expect($second['effects']['html'])->toContain($text);
    }
});

it('ที่พักว่างทั้งสองช่องผ่านได้ และคำอธิบายที่พักเป็นข้อความธรรมดา ไม่ใช่กล่องแดงเหมือน error', function () {
    $c = bkAtBooker();
    // ไม่ใช้ x-ui.alert (สีแดงเริ่มต้น = ข้อผิดพลาด) กับช่องที่ไม่บังคับ
    expect($c->html())->toMatch('/<p[^>]*data-places-hint[^>]*>[^<]*ไม่บังคับ เว้นว่างได้/')->and($c->html())->not->toMatch('/<div role="alert"[^>]*>(?:(?!<\/div>).)*กรณีพักที่เดียว/s');

    bkFill($c, ['dropoffPlace' => '', 'pickupPlace' => ''])->call('next')
        ->assertHasNoErrors()->assertSet('step', 3)->assertSet('dropoffPlace', '')->assertSet('pickupPlace', '');
});

it('error จากหลายหมวดขึ้นพร้อมกัน และช่องที่ผิดอยู่ก่อนตามลำดับในฟอร์ม (ช่องแรกที่ผิดคือที่ที่หน้าเลื่อนไป)', function () {
    $c = bkFill(bkAtBooker(), ['contactName' => '', 'contactEmail' => 'x', 'pet' => 'cat'])
        ->call('next')->assertHasErrors(['contactName', 'contactEmail', 'pet'])
        ->assertHasNoErrors(['contactPhone', 'emergencyPhone', 'arrivalBy']);

    $html = $c->html();
    $pos = fn (string $needle) => strpos($html, $needle);
    expect($pos('id="f-contactName"'))->toBeLessThan($pos('id="f-contactEmail"'));
    expect(substr_count($html, 'aria-invalid="true"'))->toBeGreaterThanOrEqual(2);
});

it('หน้ามีตัวรับเหตุการณ์ scroll-to-error ที่โฟกัสช่องแรกที่ aria-invalid หรือกล่อง error ของตัวเลือก', function () {
    bkAtBooker()->assertSeeHtml('x-on:scroll-to-error.window')->assertSeeHtml('aria-invalid');
    $html = bkFill(bkAtBooker(), ['arrivalBy' => null, 'pet' => 'cat'])->call('next')->html();
    expect($html)->toContain('data-field-error');
});

it('ปฏิเสธเบอร์ที่ไม่ใช่รูปแบบเบอร์ไทย และเบอร์ฉุกเฉินซ้ำกับเบอร์หลัก', function () {
    bkFill(bkAtBooker(), ['contactName' => 'สมชาย', 'contactPhone' => '08123', 'emergencyPhone' => '1234567890'])
        ->call('next')->assertHasErrors(['contactPhone', 'emergencyPhone'])->assertHasNoErrors('contactName')
        ->assertSee('เบอร์โทรไม่ถูกต้อง')->assertSet('step', 2)
        ->set('contactPhone', '081-234-5678')->set('emergencyPhone', '+66812345678')
        ->call('next')->assertHasErrors('emergencyPhone')->assertHasNoErrors('contactPhone')
        ->assertSee('เบอร์ฉุกเฉินต้องเป็นคนละเบอร์กับเบอร์โทรหลัก')->assertSet('step', 2);
});

it('ชื่อยาวเกิน 120 ตัวอักษรถูกปฏิเสธ', function () {
    bkFill(bkAtBooker(), ['contactName' => str_repeat('ก', 121)])
        ->call('next')->assertHasErrors('contactName')->assertSet('step', 2);
});

it('ปฏิเสธอีเมลผิดรูปแบบและค่ามาโดยที่ไม่อยู่ในตัวเลือก', function () {
    bkFill(bkAtBooker(), ['contactEmail' => 'somchai@', 'arrivalBy' => 'boat'])
        ->call('next')->assertHasErrors(['contactEmail', 'arrivalBy'])->assertSee('รูปแบบอีเมลไม่ถูกต้อง')->assertSet('step', 2);
});

it('ถูกต้องทุกช่อง: ไปหน้าสรุปในครั้งเดียว เก็บเบอร์แบบ normalize ชื่อตัดช่องว่าง อีเมลตัวพิมพ์เล็ก', function () {
    bkToSummary(bkAtBooker())
        ->assertSet('contactName', 'สมชาย ใจดี')->assertSet('contactPhone', '0812345678')
        ->assertSet('emergencyPhone', '0897654321')->assertSet('contactEmail', 'somchai@example.com')
        ->assertSet('arrivalBy', 'plane');
});

// ---------- ผู้โดยสาร: มาจากหน้าแรก อ่านอย่างเดียว ----------

it('ผู้โดยสารแสดงเป็นข้อความอ่านอย่างเดียวจาก query และลิงก์แก้ไขพาไปหน้าแรกพร้อมค่าเดิม ถามยืนยันก่อน', function () {
    $c = bkAtBooker('oneway', ['adults' => '2', 'children' => '1', 'ages' => '8'])
        ->assertSeeHtml('data-booker-passengers>ผู้ใหญ่ 2 · เด็ก 1 (8 ปี)<');
    expect($c->html())->toContain('confirm(');

    $route = bkRoute('ท่าเรือตราด', 'ท่าเรือเกาะกูด');
    $c->assertSeeHtml('href="'.e(route('home', [
        'origin' => $route->origin_port_id, 'dest' => $route->destination_port_id, 'type' => 'oneway',
        'date' => '2026-12-06', 'adults' => 2, 'children' => 1, 'ages' => '8',
    ])).'"');

    bkAtBooker('oneway', ['adults' => '3', 'children' => '2', 'ages' => '4,11'])->assertSeeHtml('data-booker-passengers>ผู้ใหญ่ 3 · เด็ก 2 (4, 11 ปี)<');
    bkAtBooker()->assertSeeHtml('data-booker-passengers>ผู้ใหญ่ 1<');
});

it('ผู้โดยสารเป็นค่าล็อก: แก้จำนวนคนหรืออายุเด็กผ่านคำขอ Livewire ไม่ได้', function (string $property, mixed $value) {
    expect(fn () => bkAtBooker()->set($property, $value))->toThrow(CannotUpdateLockedPropertyException::class);
})->with([['adults', 5], ['children', 2], ['totalPax', 9], ['childAges', [1]]]);

const BK_OVER_AGE_12 = "อายุ\u{00A0}12\u{00A0}ปีขึ้นไปนับเป็นผู้ใหญ่ กรุณาลดจำนวนเด็กและเพิ่มผู้ใหญ่";

it('อายุเด็กจาก query เกินเกณฑ์ (ผ่านมิดเดิลแวร์ไม่ได้ แต่กันค่าเสียซ้ำ): ฟอร์มไม่ผ่านและแจ้งให้แก้ที่หน้าแรก', function () {
    $c = bkFill(bkAtBooker('oneway', ['adults' => '1', 'children' => '1', 'ages' => '12']))->call('next')
        ->assertHasErrors(['childAges.0' => BK_OVER_AGE_12])->assertSet('step', 2)
        ->assertSee('กรุณากลับไปแก้ที่หน้าแรก')->assertSeeHtml('data-field-error');
    expect(\App\Models\Booking::count())->toBe(0);
});

it('อายุเด็กสูงสุดอ่านจาก config ferry.child_max_age (ตรวจซ้ำก่อนเข้าหน้าสรุป)', function () {
    config(['ferry.child_max_age' => 9]);

    bkFill(bkAtBooker('oneway', ['adults' => '1', 'children' => '1', 'ages' => '10']))
        ->call('next')->assertHasErrors('childAges.0')->assertSee("อายุ\u{00A0}10\u{00A0}ปีขึ้นไปนับเป็นผู้ใหญ่")->assertSet('step', 2);
    bkFill(bkAtBooker('oneway', ['adults' => '1', 'children' => '1', 'ages' => '9']))
        ->call('next')->assertHasNoErrors()->assertSet('step', 3);
});

// ---------- เช็กที่นั่งเทียบจำนวนคน ----------

it('ที่นั่งขาไปไม่พอจำนวนผู้โดยสาร: แจ้งชัดเจนและพากลับไปเลือกรอบขาไปใหม่ โดยข้อมูลผู้จองไม่หาย', function () {
    $out = bkOutTrip();
    $c = bkFill(bkAtBooker('oneway', ['adults' => '1', 'children' => '2', 'ages' => '4,9']));
    // C2: เด็ก 4 ขวบนั่งตัก ใช้ 2 ที่นั่ง (ผู้ใหญ่ + เด็ก 9 ขวบ) เหลือ 1 ที่ไม่พอ
    $out->update(['seats_taken' => $out->capacity - 1]);

    $c->call('next')->assertSet('step', 1)->assertSet('outTripId', null)
        ->assertSee('ที่นั่งไม่พอ')->assertSee('ต้องใช้ 2 ที่นั่ง')
        ->assertSet('contactName', 'สมชาย ใจดี')->assertSet('totalPax', 3)->assertSet('childAges', [4, 9]);

    // ปุ่มรอบที่ที่นั่งไม่พอเลือกไม่ได้ และเลือกตรงๆ ก็ถูกปฏิเสธ
    $c->call('pickOutbound', $out->id)->assertHasErrors('outTripId')->assertSet('outTripId', null);

    $other = bkTrip(bkRoute('ท่าเรือตราด', 'ท่าเรือเกาะกูด'), '2026-12-06 14:00');
    $c->call('pickOutbound', $other->id)->call('next')->assertHasNoErrors()
        ->assertSet('step', 2)
        ->call('next')->assertHasNoErrors()->assertSet('step', 3);
});

it('ที่นั่งขากลับไม่พอ: กลับไปเลือกรอบขากลับใหม่ ขาไปยังคงไว้', function () {
    $ret = bkRetTrip();
    $c = bkFill(bkAtBooker('round', ['adults' => '1', 'children' => '3', 'ages' => '4,5,6']));
    // C2: เด็ก 4 ขวบนั่งตัก ใช้ 3 ที่นั่ง เหลือ 2 ไม่พอ
    $ret->update(['seats_taken' => $ret->capacity - 2]);

    $c->call('next')->assertSet('step', 1)->assertSet('retTripId', null)->assertSet('outTripId', bkOutTrip()->id)
        ->assertSee('ขากลับ')->assertSee('ที่นั่งไม่พอ');
});

it('ที่นั่งเหลือเท่ากับจำนวนผู้โดยสารพอดี ไปต่อได้', function () {
    $out = bkOutTrip();
    $c = bkFill(bkAtBooker('oneway', ['adults' => '1', 'children' => '2', 'ages' => '4,9']));
    $out->update(['seats_taken' => $out->capacity - 2]); // C2: ใช้ 2 ที่นั่ง (เด็ก 4 ขวบนั่งตัก)

    $c->call('next')->assertHasNoErrors()->assertSet('step', 3);
});

// ---------- สัตว์เลี้ยง และที่พัก ----------

it('ค่าสัตว์เลี้ยงที่ไม่ใช่มี/ไม่มีถูกปฏิเสธ และ "มี" แจ้งชำระเพิ่มหน้าเคาน์เตอร์', function () {
    bkFill(bkAtBooker(), ['pet' => ''])->call('next')->assertHasErrors('pet')->assertSee('กรุณาเลือกว่ามีสัตว์เลี้ยงหรือไม่')->assertSet('step', 2)
        ->set('pet', 'cat')->call('next')->assertHasErrors('pet')
        ->set('pet', 'yes')->assertSee('(ชำระเงินเพิ่มหน้าเคาน์เตอร์)')
        ->call('next')->assertHasNoErrors()->assertSet('step', 3);
});

it('สัตว์เลี้ยงตั้งต้นเป็น "ไม่มี" ไม่ต้องเลือกก็ผ่าน', function () {
    bkFill(bkAtBooker(), ['pet' => 'no'])->assertSet('pet', 'no')->call('next')->assertHasNoErrors()->assertSet('step', 3);
    bkAtBooker()->assertSet('pet', 'no');
});

it('ที่พักไม่บังคับ และจำกัดความยาว', function () {
    $c = bkFill(bkAtBooker(), ['dropoffPlace' => str_repeat('ก', 191)])
        ->call('next')->assertHasErrors('dropoffPlace')->assertSet('step', 2);
    $c->set('dropoffPlace', '')->set('pickupPlace', '')->call('next')->assertHasNoErrors()->assertSet('step', 3);
});

// ---------- หน้าสรุป ----------

it('ตรวจสอบข้อมูลแล้วหน้าสรุปแสดงข้อมูลที่กรอกทั้งหมดและป้าย 3/4', function () {
    bkToSummary(bkAtBooker('round', ['adults' => '1', 'children' => '2', 'ages' => '4,11']))
        ->assertSee('ตรวจสอบข้อมูลการจอง')->assertSee('3/4')
        ->assertSee('สมชาย ใจดี')->assertSee('081-234-5678')->assertSee('089-765-4321')
        ->assertSeeHtml('somchai@<wbr>example.com')->assertSee('เครื่องบิน')
        ->assertSeeHtml('data-pax="adults">1 คน<')->assertSeeHtml('data-pax="children">2 คน (อายุ 4, 11 ปี)<')
        ->assertSee('มีสัตว์เลี้ยง')->assertSee('บ้านริมหาด รีสอร์ต')
        ->assertSee('ขาไป')->assertSee('ขากลับ');
});

it('ย้อนกลับจากหน้าสรุปไปฟอร์มผู้จอง ค่าไม่หาย และกดตรวจสอบอีกครั้งได้โดยไม่ต้องกรอกซ้ำ', function () {
    $c = bkToSummary(bkAtBooker('oneway', ['adults' => '1', 'children' => '2', 'ages' => '4,11']));

    $c->call('back')->assertSet('step', 2)
        ->assertSet('contactName', 'สมชาย ใจดี')->assertSet('contactPhone', '0812345678')
        ->assertSet('contactEmail', 'somchai@example.com')->assertSet('arrivalBy', 'plane')
        ->assertSet('totalPax', 3)->assertSet('childAges', [4, 11])->assertSet('pet', 'yes')
        ->assertSet('dropoffPlace', 'บ้านริมหาด รีสอร์ต');

    $c->call('next')->assertHasNoErrors()->assertSet('step', 3);
    $c->call('back')->call('back')->assertSet('step', 1); // ย้อนจากฟอร์มผู้จองไปหน้าเลือกรอบ
    $c->call('next')->assertSet('step', 2)->call('next')->assertHasNoErrors()->assertSet('step', 3);
});

it('ไป-กลับ: ย้อนจากฟอร์มผู้จองไปหน้าเลือกรอบ ขากลับยังอยู่', function () {
    bkAtBooker('round')->call('back')->assertSet('step', 1)->assertSet('retTripId', bkRetTrip()->id);
});

// ---------- ข้อความ error หายทันทีเมื่อแก้ค่า ----------

it('แก้ช่องข้อความ/เบอร์โทรแล้ว error ของช่องนั้นหาย ส่วนช่องอื่นยังอยู่', function () {
    $c = bkAtBooker()->call('next')->assertHasErrors(['contactName', 'contactPhone', 'emergencyPhone']);

    $c->set('contactName', 'ส')->assertHasNoErrors('contactName')->assertHasErrors(['contactPhone', 'emergencyPhone']);
    $c->set('contactPhone', '08')->assertHasNoErrors('contactPhone')->assertHasErrors('emergencyPhone');
    $c->set('emergencyPhone', '09')->assertHasNoErrors('emergencyPhone');
});

it('แก้อีเมลหรือเลือกมาโดยแล้ว error ของช่องนั้นหาย', function () {
    $c = bkAtBooker()->call('next')->assertHasErrors(['contactEmail', 'arrivalBy']);

    $c->set('contactEmail', 'a')->assertHasNoErrors('contactEmail')->assertHasErrors('arrivalBy');
    $c->set('arrivalBy', 'car')->assertHasNoErrors('arrivalBy');
});

it('error ในหน้าจอหายฝั่งเบราว์เซอร์ทันทีที่พิมพ์ (wire:dirty) ทั้งช่องกรอกและตัวเลือกมาโดย', function () {
    bkAtBooker()->call('next')
        ->assertSeeHtml('wire:dirty.remove wire:target="contactName"')
        ->assertSeeHtml('wire:dirty.remove wire:target="contactPhone"')
        // กรอบแดง (รวมสีตอนโฟกัส ซึ่งเป็นตอนที่ผู้ใช้กำลังพิมพ์) กลับเป็นสีปกติทันทีด้วย
        ->assertSeeHtml('wire:dirty.class.remove="border-danger focus:border-danger focus:ring-danger/25"')
        ->assertSeeHtml('wire:dirty.class="border-slate-300 focus:border-primary focus:ring-primary/30"')
        ->assertSeeHtml('wire:dirty.remove wire:target="contactEmail"')
        ->assertSeeHtml('wire:dirty.remove="" wire:target="arrivalBy"');
});

// ---------- ราคาบนหน้าสรุป ----------

it('หน้าสรุปแสดงราคาต่อขาและยอดรวมจากตัวคำนวณราคา: ไป-กลับ ผู้ใหญ่ 2 + เด็ก 8 ขวบ = 3,200', function () {
    bkOutTrip()->update(['price' => 600]);
    bkRetTrip()->update(['price' => 600]);
    bkRoute('ท่าเรือตราด', 'ท่าเรือเกาะกูด')->update(['child_price' => 400]);
    bkRoute('ท่าเรือเกาะกูด', 'ท่าเรือตราด')->update(['child_price' => 400]);

    $c = bkFill(bkAtBooker('round', ['adults' => '2', 'children' => '1', 'ages' => '8']))
        ->call('next')->assertHasNoErrors();

    $c->assertSet('step', 3)->assertSeeHtml('data-total="3200"')->assertSee('3,200');

    // แต่ละขาแสดงรายการของตัวเองและยอดของขานั้น (ตรวจใน HTML ที่แสดงผล ไม่ใช่ JSON ของคำตอบ)
    $html = $c->html();
    foreach (['outbound' => 'รวมขาไป', 'return' => 'รวมขากลับ'] as $dir => $legTotal) {
        expect(preg_match('/data-price-leg="'.$dir.'".*?<\/p>/s', $html, $m))->toBe(1);
        $text = preg_replace('/\s+/u', ' ', preg_replace('/<[^>]*>/', ' ', $m[0]));
        expect($text)->toContain('ผู้ใหญ่ 2 × 600 = 1,200 บาท')->toContain('เด็ก 1 × 400 = 400 บาท')
            ->toContain($legTotal.' 1,600 บาท')->not->toContain('เด็กเล็ก');
    }
});

it('หน้าสรุปเที่ยวเดียว เด็ก 4 ขวบแสดงเป็นเด็กเล็กฟรี', function () {
    bkOutTrip()->update(['price' => 600]);
    bkRoute('ท่าเรือตราด', 'ท่าเรือเกาะกูด')->update(['child_price' => 400]);

    $c = bkFill(bkAtBooker('oneway', ['adults' => '2', 'children' => '1', 'ages' => '4']))
        ->call('next')->assertHasNoErrors();

    $c->assertSet('step', 3)->assertSee('เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง) 1 × 0 = 0 บาท')->assertDontSee('ขากลับ')
        ->assertSeeHtml('data-total="1200"');
});
