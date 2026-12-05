<?php

use App\Livewire\Reserve\Wizard;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Wizard ขั้นที่ 4 "ข้อมูลผู้จอง" (6 หน้าย่อย) และหน้าพักของขั้นสรุป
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

/** ไปถึงขั้นข้อมูลผู้จอง หน้าย่อย 1/6 (เที่ยวเดียว: ขาไป 6 ธ.ค. 11:00; ไป-กลับ: กลับ 7 ธ.ค. 13:00) */
function bkAtBooker(string $type = 'oneway')
{
    $c = Livewire::test(Wizard::class)->set('tripType', $type)->call('next')->assertSet('step', 2)
        ->set('outDate', '2026-12-06')->call('pickOutbound', bkOutTrip()->id)->call('next');
    if ($type === 'round') {
        $c->assertSet('step', 3)->set('retDate', '2026-12-07')->call('pickReturn', bkRetTrip()->id)->call('next');
    }

    return $c->assertHasNoErrors()->assertSet('step', 4)->assertSet('sub', 1);
}

/** กรอกหน้าย่อยที่ 1..$upto ด้วยค่าที่ถูกต้องแล้วกดถัดไป */
function bkFill($c, int $upto)
{
    $pages = [
        1 => fn ($c) => $c->set('contactName', '  สมชาย ใจดี ')->set('contactPhone', '081-234-5678')->set('emergencyPhone', '+66 89 765 4321'),
        2 => fn ($c) => $c->set('contactEmail', ' Somchai@Example.COM ')->set('arrivalBy', 'plane'),
        3 => fn ($c) => $c->set('totalPax', 3)->set('childAges', [4, 11]),
        4 => fn ($c) => $c->set('pet', 'yes'),
        5 => fn ($c) => $c->set('dropoffPlace', 'บ้านริมหาด รีสอร์ต')->set('pickupPlace', 'บ้านริมหาด รีสอร์ต'),
        6 => fn ($c) => $c,
    ];
    for ($i = 1; $i <= $upto; $i++) {
        $pages[$i]($c)->call('next')->assertHasNoErrors();
    }

    return $c;
}

// ---------- หัวข้อและป้ายหน้าย่อย ----------

it('ขั้นที่ 4 ใช้หัวข้อ "ข้อมูลผู้จอง" ป้ายแสดงหน้าย่อย n/6 และบอกตำแหน่งขั้นของทั้ง flow', function () {
    bkAtBooker()->assertSee('ข้อมูลผู้จอง')->assertDontSee('ข้อมูลผู้โดยสาร')
        ->assertSeeHtml('data-step="1"')->assertSee('1/6')->assertSee('ขั้นที่ 3 จาก 5');

    bkFill(bkAtBooker('round'), 1)->assertSet('sub', 2)
        ->assertSee('ข้อมูลผู้จอง')->assertSee('2/6')->assertSee('ขั้นที่ 4 จาก 6');
});

// ---------- 1/6 ชื่อและเบอร์โทร ----------

it('1/6 ว่างทั้งหมด: แจ้งข้อผิดพลาดภาษาไทยทุกช่องและไม่ไปต่อ', function () {
    bkAtBooker()->assertSeeHtml('placeholder="08X-XXX-XXXX"')
        ->call('next')
        ->assertHasErrors(['contactName', 'contactPhone', 'emergencyPhone'])
        ->assertSet('sub', 1)
        ->assertSee('กรุณากรอกชื่อผู้จอง')->assertSee('กรุณากรอกเบอร์โทรหลัก')->assertSee('กรุณากรอกเบอร์ฉุกเฉิน');
});

it('1/6 ปฏิเสธเบอร์ที่ไม่ใช่รูปแบบเบอร์ไทย และเบอร์ฉุกเฉินซ้ำกับเบอร์หลัก', function () {
    bkAtBooker()->set('contactName', 'สมชาย')->set('contactPhone', '08123')->set('emergencyPhone', '1234567890')
        ->call('next')->assertHasErrors(['contactPhone', 'emergencyPhone'])->assertHasNoErrors('contactName')
        ->assertSee('เบอร์โทรไม่ถูกต้อง')->assertSet('sub', 1)
        ->set('contactPhone', '081-234-5678')->set('emergencyPhone', '+66812345678')
        ->call('next')->assertHasErrors('emergencyPhone')->assertHasNoErrors('contactPhone')
        ->assertSee('เบอร์ฉุกเฉินต้องเป็นคนละเบอร์กับเบอร์โทรหลัก')->assertSet('sub', 1);
});

it('1/6 ชื่อยาวเกิน 120 ตัวอักษรถูกปฏิเสธ', function () {
    bkAtBooker()->set('contactName', str_repeat('ก', 121))->set('contactPhone', '0812345678')->set('emergencyPhone', '0897654321')
        ->call('next')->assertHasErrors('contactName')->assertSet('sub', 1);
});

it('1/6 ถูกต้อง: ไปหน้าย่อย 2 และเก็บเบอร์แบบ normalize ชื่อตัดช่องว่าง', function () {
    bkFill(bkAtBooker(), 1)->assertSet('sub', 2)
        ->assertSet('contactName', 'สมชาย ใจดี')
        ->assertSet('contactPhone', '0812345678')
        ->assertSet('emergencyPhone', '0897654321');
});

// ---------- 2/6 อีเมลและมาโดย ----------

it('2/6 แสดงคำเตือนสีแดงเรื่องอีเมลจริง และต้องกรอกอีเมลกับเลือกมาโดย', function () {
    bkFill(bkAtBooker(), 1)
        ->assertSee('กรุณาใส่อีเมลที่ใช้งานได้จริง')
        ->assertSee('ขับรถ')->assertSee('เครื่องบิน')->assertSee('รถทัวร์')
        ->call('next')->assertHasErrors(['contactEmail', 'arrivalBy'])->assertSet('sub', 2)
        ->assertSee('กรุณากรอกอีเมล')->assertSee('กรุณาเลือกว่าเดินทางมาท่าเรือโดยอะไร');
});

it('2/6 ปฏิเสธอีเมลผิดรูปแบบและค่ามาโดยที่ไม่อยู่ในตัวเลือก', function () {
    bkFill(bkAtBooker(), 1)->set('contactEmail', 'somchai@')->set('arrivalBy', 'boat')
        ->call('next')->assertHasErrors(['contactEmail', 'arrivalBy'])->assertSee('รูปแบบอีเมลไม่ถูกต้อง')->assertSet('sub', 2);
});

it('2/6 ถูกต้อง: อีเมลตัดช่องว่างและเป็นตัวพิมพ์เล็ก', function () {
    bkFill(bkAtBooker(), 2)->assertSet('sub', 3)->assertSet('contactEmail', 'somchai@example.com')->assertSet('arrivalBy', 'plane');
});

// ---------- 3/6 จำนวนผู้โดยสาร ----------

it('3/6 stepper ซิงก์กัน: ผู้ใหญ่ + เด็ก = รวม ผู้ใหญ่อย่างน้อย 1 และไม่เกินจำนวนสูงสุด', function () {
    config(['ferry.max_passengers' => 10]);
    $c = bkFill(bkAtBooker(), 2)
        ->assertSet('totalPax', 1)->assertSet('adults', 1)->assertSet('children', 0);

    $state = fn () => [$c->get('totalPax'), $c->get('adults'), $c->get('children'), count($c->get('childAges'))];

    $c->set('totalPax', 4);   expect($state())->toBe([4, 1, 3, 3]); // รวมเพิ่ม: เพิ่มเป็นเด็ก (ผู้ใหญ่คงเดิม)
    $c->set('adults', 3);     expect($state())->toBe([6, 3, 3, 3]); // ผู้ใหญ่เพิ่ม: รวมเพิ่มตาม
    $c->set('children', 0);   expect($state())->toBe([3, 3, 0, 0]);
    $c->set('totalPax', 2);   expect($state())->toBe([2, 2, 0, 0]); // รวมน้อยกว่าผู้ใหญ่: ลดผู้ใหญ่
    $c->set('adults', 0);     expect($state())->toBe([1, 1, 0, 0]); // ผู้ใหญ่อย่างน้อย 1
    $c->set('totalPax', 0);   expect($state())->toBe([1, 1, 0, 0]);
    $c->set('totalPax', 99);  expect($state())->toBe([10, 1, 9, 9]); // ไม่เกิน max_passengers
    $c->set('adults', 4);     expect($state())->toBe([10, 4, 6, 6]); // ผู้ใหญ่เพิ่มเมื่อเต็มแล้ว: ลดเด็กแทน
    $c->set('children', 20);  expect($state())->toBe([10, 4, 6, 6]);
    $c->set('adults', 12);    expect($state())->toBe([10, 10, 0, 0]);
});

it('3/6 ช่องอายุเด็กเพิ่ม/ลดตามจำนวนเด็ก และคงค่าที่กรอกไว้', function () {
    $c = bkFill(bkAtBooker(), 2)->set('children', 3)->set('childAges', [2, 5, 9])
        ->assertSeeHtml('name="childAges.2"');
    $c->set('children', 2)->assertSet('childAges', [2, 5])->assertDontSeeHtml('name="childAges.2"');
    $c->set('children', 3)->assertSet('childAges', [2, 5, null]);
});

const BK_OVER_AGE_12 = "อายุ\u{00A0}12\u{00A0}ปีขึ้นไปนับเป็นผู้ใหญ่ กรุณาลดจำนวนเด็กและเพิ่มผู้ใหญ่";

it('3/6 อายุเกิน: บอกสิ่งที่ต้องทำ ช่องนั้นขยายเต็มแถว และตัดบรรทัดได้เฉพาะระหว่างสองวลี', function () {
    $c = bkFill(bkAtBooker(), 2)->set('totalPax', 3)->set('childAges', [5, 12])->call('next')
        ->assertHasErrors(['childAges.1' => BK_OVER_AGE_12])->assertHasNoErrors('childAges.0');
    $html = $c->html();
    // ช่องที่อายุเกินกินเต็มแถว ช่องที่ถูกต้องยังครึ่งแถว
    expect($html)->toMatch('/<div class="col-span-2"[^>]*>\s*<label for="f-childAges-1"/')
        ->not->toMatch('/<div class="col-span-2"[^>]*>\s*<label for="f-childAges-0"/');
    // แต่ละวลีอยู่ใน inline-block (ไม่ถูกตัดกลางวลี) ช่องว่างปกติระหว่างวลีเป็นจุดเดียวที่ขึ้นบรรทัดใหม่ได้
    expect($html)->toContain('<p id="f-childAges-1-error"')
        ->toContain("<span class=\"inline-block\">อายุ\u{00A0}12\u{00A0}ปีขึ้นไปนับเป็นผู้ใหญ่</span> <span class=\"inline-block\">กรุณาลดจำนวนเด็กและเพิ่มผู้ใหญ่</span>");

    $c->set('childAges', [5, 11])->call('next')->assertHasNoErrors()->assertSet('sub', 4);
});

it('3/6 อายุเด็กต้องกรอกครบ เป็นตัวเลข 0–11 ปี และ 12 ปีขึ้นไปแจ้งว่านับเป็นผู้ใหญ่', function () {
    $c = bkFill(bkAtBooker(), 2)->set('children', 4)->set('childAges', ['', 'abc', 12, -1])
        ->call('next')->assertHasErrors(['childAges.0', 'childAges.1', 'childAges.2', 'childAges.3'])->assertSet('sub', 3)
        ->assertHasErrors([
            'childAges.0' => 'กรุณากรอกอายุ',
            'childAges.1' => "ใส่ตัวเลข 0–11\u{00A0}ปี",
            'childAges.2' => BK_OVER_AGE_12,
            'childAges.3' => "ใส่ตัวเลข 0–11\u{00A0}ปี",
        ]);
    // ช่องอายุกว้างครึ่งจอ: ข้อความสั้น ไม่ซ้ำ "เด็กคนที่ n" (มีในป้ายช่องแล้ว) และเลขติดกับหน่วยเสมอ
    // ยกเว้นอายุเกิน ที่บอกสิ่งที่ต้องทำ (ช่องนั้นขยายเต็มแถว มีเทสต์แยก)
    foreach (array_diff_key($c->errors()->get('childAges.*'), ['childAges.2' => 1]) as $messages) {
        expect(mb_strlen($messages[0]))->toBeLessThanOrEqual(32)->and($messages[0])->not->toContain('คนที่');
    }

    $c->set('childAges', [0, 11, '3', 7])->call('next')->assertHasNoErrors()->assertSet('sub', 4)
        ->assertSet('childAges', [0, 11, 3, 7]);
});

// ---------- 3/6 เช็กที่นั่งเทียบจำนวนคน ----------

it('ที่นั่งขาไปไม่พอจำนวนผู้โดยสาร: แจ้งชัดเจนและพากลับไปเลือกรอบขาไปใหม่ โดยข้อมูลผู้จองไม่หาย', function () {
    $out = bkOutTrip();
    $c = bkFill(bkAtBooker(), 2)->set('totalPax', 3)->set('childAges', [4, 9]);
    $out->update(['seats_taken' => $out->capacity - 2]); // เหลือ 2 ที่ น้อยกว่า 3 คน

    $c->call('next')->assertSet('step', 2)->assertSet('outTripId', null)
        ->assertSee('ที่นั่งไม่พอ')->assertSee('3 คน')
        ->assertSet('contactName', 'สมชาย ใจดี')->assertSet('totalPax', 3)->assertSet('childAges', [4, 9]);

    // ปุ่มรอบที่ที่นั่งไม่พอเลือกไม่ได้ และเลือกตรงๆ ก็ถูกปฏิเสธ
    $c->call('pickOutbound', $out->id)->assertHasErrors('outTripId')->assertSet('outTripId', null);

    $other = bkTrip(bkRoute('ท่าเรือตราด', 'ท่าเรือเกาะกูด'), '2026-12-06 14:00');
    $c->call('pickOutbound', $other->id)->call('next')->assertHasNoErrors()
        ->assertSet('step', 4)->assertSet('sub', 3)
        ->call('next')->assertHasNoErrors()->assertSet('sub', 4);
});

it('ที่นั่งขากลับไม่พอ: กลับไปเลือกรอบขากลับใหม่ ขาไปยังคงไว้', function () {
    $ret = bkRetTrip();
    $c = bkFill(bkAtBooker('round'), 2)->set('adults', 4); // ผู้ใหญ่ 4 คน ไม่มีเด็ก (รวม 4)
    $ret->update(['seats_taken' => $ret->capacity - 3]);

    $c->call('next')->assertSet('step', 3)->assertSet('retTripId', null)->assertSet('outTripId', bkOutTrip()->id)
        ->assertSee('ขากลับ')->assertSee('ที่นั่งไม่พอ');
});

it('ที่นั่งเหลือเท่ากับจำนวนผู้โดยสารพอดี ไปต่อได้', function () {
    $out = bkOutTrip();
    $c = bkFill(bkAtBooker(), 2)->set('totalPax', 3)->set('childAges', [4, 9]);
    $out->update(['seats_taken' => $out->capacity - 3]);

    $c->call('next')->assertHasNoErrors()->assertSet('step', 4)->assertSet('sub', 4);
});

// ---------- 4/6 สัตว์เลี้ยง ----------

it('4/6 ค่าที่ไม่ใช่มี/ไม่มีถูกปฏิเสธ และ "มี" แจ้งชำระเพิ่มหน้าเคาน์เตอร์', function () {
    bkFill(bkAtBooker(), 3)->assertSet('sub', 4)
        ->set('pet', '')->call('next')->assertHasErrors('pet')->assertSee('กรุณาเลือกว่ามีสัตว์เลี้ยงหรือไม่')->assertSet('sub', 4)
        ->set('pet', 'cat')->call('next')->assertHasErrors('pet')
        ->set('pet', 'yes')->assertSee('(ชำระเงินเพิ่มหน้าเคาน์เตอร์)')
        ->call('next')->assertHasNoErrors()->assertSet('sub', 5);
});

// ---------- 5/6 ที่พัก ----------

it('5/6 ที่พักไม่บังคับ มีข้อความแดงกรณีพักที่เดียว และจำกัดความยาว', function () {
    $c = bkFill(bkAtBooker(), 4)->assertSet('sub', 5)
        ->assertSee('กรณีพักที่เดียว ใส่ชื่อที่พักเหมือนกัน');

    $c->set('dropoffPlace', str_repeat('ก', 191))->call('next')->assertHasErrors('dropoffPlace')->assertSet('sub', 5)
        ->set('dropoffPlace', '')->set('pickupPlace', '')->call('next')->assertHasNoErrors()->assertSet('sub', 6);
});

// ---------- 6/6 และหน้าสรุป ----------

it('6/6 มีภาพประกอบ SVG และปุ่มตรวจสอบข้อมูลพาไปหน้าสรุปที่แสดงข้อมูลที่กรอกทั้งหมด', function () {
    $c = bkFill(bkAtBooker('round'), 5)->assertSet('sub', 6)
        ->assertSeeHtml('data-illustration="booker-ready"')->assertSee('ตรวจสอบข้อมูล');

    $c->call('next')->assertHasNoErrors()->assertSet('step', 5)
        ->assertSee('ตรวจสอบข้อมูลการจอง')->assertSee('5/6')
        ->assertSee('สมชาย ใจดี')->assertSee('081-234-5678')->assertSee('089-765-4321')
        ->assertSeeHtml('somchai@<wbr>example.com')->assertSee('เครื่องบิน')
        ->assertSeeHtml('data-pax="adults">1 คน<')->assertSeeHtml('data-pax="children">2 คน (อายุ 4, 11 ปี)<')
        ->assertSee('มีสัตว์เลี้ยง')->assertSee('บ้านริมหาด รีสอร์ต')
        ->assertSee('ขาไป')->assertSee('ขากลับ');
});

it('ย้อนกลับทุกหน้าย่อยแล้วค่าไม่หาย และเดินหน้าใหม่ได้โดยไม่ต้องกรอกซ้ำ', function () {
    $c = bkFill(bkAtBooker(), 6)->assertSet('step', 5);

    $c->call('back')->assertSet('step', 4)->assertSet('sub', 6);
    foreach ([5, 4, 3, 2, 1] as $sub) {
        $c->call('back')->assertSet('step', 4)->assertSet('sub', $sub);
    }
    $c->call('back')->assertSet('step', 2); // เที่ยวเดียว: ย้อนจากหน้าย่อยแรกไปขั้นรอบขาไป

    $c->assertSet('contactName', 'สมชาย ใจดี')->assertSet('contactPhone', '0812345678')
        ->assertSet('contactEmail', 'somchai@example.com')->assertSet('arrivalBy', 'plane')
        ->assertSet('totalPax', 3)->assertSet('childAges', [4, 11])->assertSet('pet', 'yes')
        ->assertSet('dropoffPlace', 'บ้านริมหาด รีสอร์ต');

    $c->call('next')->assertSet('step', 4)->assertSet('sub', 1);
    for ($i = 0; $i < 6; $i++) {
        $c->call('next')->assertHasNoErrors();
    }
    $c->assertSet('step', 5);
});

it('ไป-กลับ: ย้อนจากหน้าย่อยแรกไปขั้นรอบขากลับ', function () {
    bkAtBooker('round')->call('back')->assertSet('step', 3)->assertSet('retTripId', bkRetTrip()->id);
});

// ---------- ข้อความ error หายทันทีเมื่อแก้ค่า (ขั้นที่ 5 งานที่ 1) ----------

it('แก้ช่องข้อความ/เบอร์โทรแล้ว error ของช่องนั้นหาย ส่วนช่องอื่นยังอยู่', function () {
    $c = bkAtBooker()->call('next')->assertHasErrors(['contactName', 'contactPhone', 'emergencyPhone']);

    $c->set('contactName', 'ส')->assertHasNoErrors('contactName')->assertHasErrors(['contactPhone', 'emergencyPhone']);
    $c->set('contactPhone', '08')->assertHasNoErrors('contactPhone')->assertHasErrors('emergencyPhone');
    $c->set('emergencyPhone', '09')->assertHasNoErrors('emergencyPhone');
});

it('แก้อีเมลหรือเลือกมาโดยแล้ว error ของช่องนั้นหาย', function () {
    $c = bkFill(bkAtBooker(), 1)->call('next')->assertHasErrors(['contactEmail', 'arrivalBy']);

    $c->set('contactEmail', 'a')->assertHasNoErrors('contactEmail')->assertHasErrors('arrivalBy');
    $c->set('arrivalBy', 'car')->assertHasNoErrors('arrivalBy');
});

it('แก้อายุเด็กรายคนแล้ว error ของคนนั้นหาย คนอื่นยังอยู่', function () {
    $c = bkFill(bkAtBooker(), 2)->set('totalPax', 3)->call('next')->assertHasErrors(['childAges.0', 'childAges.1']);

    $c->set('childAges.1', '7')->assertHasNoErrors('childAges.1')->assertHasErrors('childAges.0');
});

it('error ในหน้าจอหายฝั่งเบราว์เซอร์ทันทีที่พิมพ์ (wire:dirty) ทั้งช่องกรอกและตัวเลือกมาโดย', function () {
    bkAtBooker()->call('next')
        ->assertSeeHtml('wire:dirty.remove wire:target="contactName"')
        ->assertSeeHtml('wire:dirty.remove wire:target="contactPhone"')
        // กรอบแดง (รวมสีตอนโฟกัส ซึ่งเป็นตอนที่ผู้ใช้กำลังพิมพ์) กลับเป็นสีปกติทันทีด้วย
        ->assertSeeHtml('wire:dirty.class.remove="border-danger focus:border-danger focus:ring-danger/25"')
        ->assertSeeHtml('wire:dirty.class="border-slate-300 focus:border-primary focus:ring-primary/30"');

    bkFill(bkAtBooker(), 1)->call('next')
        ->assertSeeHtml('wire:dirty.remove wire:target="contactEmail"')
        ->assertSeeHtml('wire:dirty.remove="" wire:target="arrivalBy"');
});

it('สัตว์เลี้ยงตั้งต้นเป็น "ไม่มี" กดถัดไปได้เลยโดยไม่ต้องเลือก', function () {
    bkFill(bkAtBooker(), 3)->assertSet('sub', 4)->assertSet('pet', 'no')
        ->call('next')->assertHasNoErrors()->assertSet('sub', 5);
});

it('ช่องอายุเด็กเป็นช่องข้อความแบบตัวเลข ไม่มีลูกศรขึ้น-ลง', function () {
    $html = bkFill(bkAtBooker(), 2)->set('totalPax', 2)->html();

    preg_match('/<input[^>]*name="childAges\.0"[^>]*>/', $html, $m);
    expect($m[0] ?? '')->toContain('type="text"')->toContain('inputmode="numeric"')
        ->toContain('pattern="[0-9]*"')->not->toContain('type="number"');
});

it('อายุเด็กสูงสุดของ wizard อ่านจาก config ferry.child_max_age', function () {
    config(['ferry.child_max_age' => 9]);

    bkFill(bkAtBooker(), 2)->assertSee('อายุไม่เกิน 9 ปี')->assertSee('อายุ 10 ปีขึ้นไป')
        ->set('totalPax', 2)->set('childAges', [10])
        ->call('next')->assertHasErrors('childAges.0')->assertSee("อายุ\u{00A0}10\u{00A0}ปีขึ้นไปนับเป็นผู้ใหญ่")->assertSee('กรุณาลดจำนวนเด็กและเพิ่มผู้ใหญ่')->assertSet('sub', 3)
        ->set('childAges', [9])->call('next')->assertHasNoErrors()->assertSet('sub', 4);
});

// ---------- ราคาบนหน้าสรุป (ขั้นที่ 5) ----------

it('หน้าสรุปแสดงราคาต่อขาและยอดรวมจากตัวคำนวณราคา: ไป-กลับ ผู้ใหญ่ 2 + เด็ก 8 ขวบ = 3,200', function () {
    bkOutTrip()->update(['price' => 600]);
    bkRetTrip()->update(['price' => 600]);
    bkRoute('ท่าเรือตราด', 'ท่าเรือเกาะกูด')->update(['child_price' => 400]);
    bkRoute('ท่าเรือเกาะกูด', 'ท่าเรือตราด')->update(['child_price' => 400]);

    $c = bkFill(bkAtBooker('round'), 2)->set('adults', 2)->set('totalPax', 3)->set('childAges', [8])->call('next')->assertHasNoErrors();
    foreach ([4, 5, 6] as $sub) {
        $c->assertSet('sub', $sub)->call('next')->assertHasNoErrors();
    }

    $c->assertSet('step', 5)->assertSeeHtml('data-total="3200"')->assertSee('3,200');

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

    $c = bkFill(bkAtBooker(), 2)->set('adults', 2)->set('totalPax', 3)->set('childAges', [4])->call('next')->assertHasNoErrors();
    foreach ([4, 5, 6] as $sub) {
        $c->assertSet('sub', $sub)->call('next')->assertHasNoErrors();
    }

    $c->assertSet('step', 5)->assertSee('เด็กเล็ก (ฟรี) 1 × 0 = 0 บาท')->assertDontSee('ขากลับ')
        ->assertSeeHtml('data-total="1200"');
});
