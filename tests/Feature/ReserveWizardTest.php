<?php

use App\Livewire\Reserve\Wizard;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Wizard จองเรือ ขั้น 1–3 (/reserve) ข้อมูลจาก DatabaseSeeder บน SQLite :memory:
 * เวลาตั้งตายตัวเป็นเวลาไทยเสมอ: 5 ธ.ค. 2026 09:00 น. (รอบ 08:00 ของวันนี้ออกไปแล้ว)
 */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

function wz()
{
    return Livewire::test(Wizard::class);
}

function pid(string $name): int
{
    return Port::where('name', $name)->value('id');
}

function iid(string $slug): int
{
    return Island::where('slug', $slug)->value('id');
}

// ---------- เส้นทาง ----------

it('เปิด /reserve ได้ทุกสภาพแวดล้อม และไม่ชนกับหน้าจองเดิม', function () {
    foreach (['local', 'testing', 'production', 'staging'] as $env) {
        app()->detectEnvironment(fn () => $env);
        $this->get(reserveUrl())->assertOk()->assertSee('เลือกรอบเรือ');
    }
    expect(route('reserve', absolute: false))->toBe('/reserve');
});

// ---------- ค่าเริ่มต้นและเส้นทาง (ไม่มีหน้าเลือกเรือแล้ว: เส้นทางมาจากหน้าแรก) ----------

it('ค่าเริ่มต้น: ไป-กลับ ท่าแรก เกาะแรก ขากลับจากเกาะเดียวกันกลับท่าเดิม วันนี้ ป้ายขั้น 1/4', function () {
    wz()->assertSet('step', 1)
        ->assertSet('tripType', 'round')
        ->assertSet('outPortId', pid('ท่าเรือตราด'))
        ->assertSet('outIslandId', iid('koh-kood'))
        ->assertSet('retIslandId', iid('koh-kood'))
        ->assertSet('retPortId', pid('ท่าเรือตราด'))
        ->assertSet('outDate', '2026-12-05')
        ->assertSet('retDate', '2026-12-05')
        ->assertSee('เลือกรอบเรือ')->assertSee('1/4')->assertDontSee('เลือกข้อมูลเรือ');
});

it('ป้ายขั้นเป็น x/4 ทั้งไป-กลับและเที่ยวเดียว ส่วนขากลับซ่อนเมื่อเที่ยวเดียว', function () {
    wz()->assertSeeHtml('data-section="return"')->assertSee('1/4')
        ->set('tripType', 'oneway')->assertDontSeeHtml('data-section="return"')->assertSee('1/4')->assertDontSee('1/5')
        ->set('tripType', 'round')->assertSeeHtml('data-section="return"')->assertSee('1/4');
});

it('ขากลับแสดงวันและรอบทันทีโดยไม่ต้องเลือกรอบขาไปก่อน (W1) และยังแสดงหลังเลือกขาไป', function () {
    wz()->assertDontSeeHtml('data-return-hint')->assertSee('รอบเรือขากลับ (')
        ->set('outDate', '2026-12-06')->call('pickOutbound', tripAt(koodRoute(), '2026-12-06 11:00')->id)
        ->assertDontSeeHtml('data-return-hint')->assertSee('รอบเรือขากลับ (');
});

it('ขากลับตามเกาะปลายทางขาไปจนกว่าผู้ใช้เลือกเกาะขากลับเอง', function () {
    $c = wz()->set('outPortId', pid('ท่าเรือแหลมงอบ'))
        ->assertSet('retIslandId', iid('koh-mak'))
        ->assertSet('retPortId', pid('ท่าเรือแหลมงอบ'));

    // เลือกเกาะขากลับเอง: ไปเกาะหมาก กลับจากเกาะกูดเข้าตราด
    $c->set('retIslandId', iid('koh-kood'))->assertSet('retPortId', pid('ท่าเรือตราด'));

    // เปลี่ยนท่าขาไปภายหลัง ไม่เขียนทับเกาะขากลับที่ผู้ใช้เลือกเอง
    $c->set('outPortId', pid('ท่าเรือตราด'))->assertSet('retIslandId', iid('koh-kood'));
});

it('แถบสรุปค่าค้นหาแสดงเส้นทาง วัน ผู้โดยสาร และปุ่มแก้ไขพาไปหน้าแรกพร้อมค่าเดิมครบ', function () {
    $c = Livewire::withQueryParams(['adults' => '2', 'children' => '1', 'ages' => '7'])->test(Wizard::class)->set('outDate', '2026-12-06')->set('retDate', '2026-12-08')
        ->assertSeeHtml('data-search-summary')->assertSeeText('ท่าเรือตราด → ท่าเรือเกาะกูด')->assertSee('ไป-กลับ')
        ->assertSee('ผู้ใหญ่ 2 คน')->assertSee('เด็ก 1 คน')->assertSeeHtml('data-edit-search');
    $route = koodRoute();
    $href = route('home', [
        'origin' => $route->origin_port_id, 'dest' => $route->destination_port_id, 'type' => 'round',
        'date' => '2026-12-06', 'ret' => '2026-12-08', 'adults' => 2, 'children' => 1, 'ages' => '7',
    ]);
    $c->assertSeeHtml('href="'.e($href).'"');
});

it('คู่เส้นทางที่ไม่มีจริง (ค่าตั้งผิด) ไปต่อไม่ได้ ยังอยู่ขั้น 1 พร้อมข้อความ', function () {
    wz()->set('outIslandId', iid('koh-mak'))->set('outDate', '2026-12-06')->call('next')
        ->assertHasErrors(['outTripId'])->assertSet('step', 1);
});

// ---------- ขั้น 2: วันที่และรอบขาไป ----------

function koodRoute(): Route
{
    return Route::where('origin_port_id', pid('ท่าเรือตราด'))->where('destination_port_id', pid('ท่าเรือเกาะกูด'))->first();
}

function tripAt(Route $route, string $at): Trip
{
    return Trip::where('route_id', $route->id)->where('departs_at', Carbon::parse($at)->format('Y-m-d H:i:s'))->firstOrFail();
}

/** หน้าเลือกรอบด้วยค่าเริ่มต้น (ตราด → เกาะกูด ไป-กลับ) */
function atStep2(array $set = [])
{
    $c = wz();
    foreach ($set as $k => $v) {
        $c->set($k, $v);
    }

    return $c->assertSet('step', 1);
}

it('ขั้น 2 แสดงช่องวันที่แบบ dd/mm/yyyy ค่าภายในเป็น ISO และจำกัดช่วงตาม config', function () {
    atStep2()->assertSee('05/12/2026')
        ->assertSeeHtml('value="2026-12-05"')
        ->assertSeeHtml('min="2026-12-05"')
        ->assertSeeHtml('max="2027-01-19"') // วันนี้ + 45 วัน
        ->assertSee('1/4')->assertSeeHtml('data-tone="green"');

    config(['ferry.booking_max_advance_days' => 10]);
    atStep2()->assertSeeHtml('max="2026-12-15"');
});

it('รอบดึงจากฐานข้อมูลตามเส้นทางและวัน และหัวข้อแสดงจำนวนรอบจริงของวันนั้น', function () {
    $c = atStep2()->set('outDate', '2026-12-06')
        ->assertSee('รอบเรือขาไป (3 รอบต่อวัน)')
        ->assertSeeInOrder(['08:00', '11:00', '14:00'])
        ->assertDontSee('08:30'); // รอบของเส้นทางแหลมงอบ → เกาะหมาก ต้องไม่ปน

    Trip::create(['route_id' => koodRoute()->id, 'departs_at' => '2026-12-06 17:30', 'arrives_at' => '2026-12-06 18:40', 'price' => 450, 'capacity' => 40]);
    $c->set('outDate', '2026-12-07')->set('outDate', '2026-12-06')
        ->assertSee('รอบเรือขาไป (4 รอบต่อวัน)')->assertSee('17:30');

    // เส้นทางอื่นได้รอบของเส้นทางนั้น
    atStep2(['outPortId' => pid('ท่าเรือแหลมงอบ')])->set('outDate', '2026-12-06')
        ->assertSee('รอบเรือขาไป (3 รอบต่อวัน)')->assertSeeInOrder(['08:30', '12:00', '15:00']);
});

it('รอบที่ที่นั่งเหลือ 0 แสดงเต็มและเลือกไม่ได้', function () {
    $full = tripAt(koodRoute(), '2026-12-06 11:00');
    $full->update(['seats_taken' => $full->capacity]);

    atStep2()->set('outDate', '2026-12-06')
        ->assertSeeHtml('data-state="full"')->assertSee('เต็ม')
        ->call('pickOutbound', $full->id)
        ->assertHasErrors(['outTripId'])->assertSee('รอบนี้เต็มหรือปิดจองแล้ว')
        ->assertSet('outTripId', null);
});

it('รอบที่ออกไปแล้ววันนี้เลือกไม่ได้ รอบที่ยังไม่ออกเลือกได้', function () {
    $gone = tripAt(koodRoute(), '2026-12-05 08:00');
    $open = tripAt(koodRoute(), '2026-12-05 11:00');

    atStep2()->assertSee('ออกแล้ว')
        ->call('pickOutbound', $gone->id)->assertHasErrors(['outTripId'])->assertSet('outTripId', null)
        ->call('pickOutbound', $open->id)->assertHasNoErrors()->assertSet('outTripId', $open->id)
        ->assertSeeHtml('data-state="selected"');
});

it('รอบของเส้นทางหรือวันอื่นถูกปฏิเสธแม้ส่งมาตรงๆ', function () {
    $otherDay = tripAt(koodRoute(), '2026-12-07 11:00');
    $otherRoute = Trip::where('route_id', '!=', koodRoute()->id)->whereDate('departs_at', '2026-12-05')->where('departs_at', '>', now())->first();

    atStep2()->call('pickOutbound', $otherDay->id)->assertHasErrors(['outTripId'])
        ->call('pickOutbound', $otherRoute->id)->assertHasErrors(['outTripId'])->assertSet('outTripId', null);
});

it('วันที่ไม่มีรอบแสดงข้อความที่เข้าใจง่าย และไปต่อไม่ได้', function () {
    Trip::where('route_id', koodRoute()->id)->whereDate('departs_at', '2026-12-10')->delete();

    atStep2()->set('outDate', '2026-12-10')
        ->assertSee('วันที่เลือกยังไม่มีรอบเรือ')->assertSee('รอบเรือขาไป (0 รอบต่อวัน)')
        ->call('next')->assertHasErrors(['outTripId'])->assertSee('กรุณาเลือกรอบเรือขาไป')->assertSet('step', 1);
});

it('ปฏิเสธวันย้อนหลังและวันที่เกินช่วงจองล่วงหน้า', function () {
    atStep2()->set('outDate', '2026-12-04')->call('next')
        ->assertHasErrors(['outDate'])->assertSee('เลือกวันเดินทางตั้งแต่วันนี้เป็นต้นไป')->assertSet('step', 1);

    atStep2()->set('outDate', '2027-01-20')->call('next')
        ->assertHasErrors(['outDate'])->assertSee('จองล่วงหน้าได้ไม่เกิน 45 วัน')->assertSet('step', 1);

    atStep2()->set('outDate', 'ไม่ใช่วันที่')->call('next')
        ->assertHasErrors(['outDate'])->assertSee('กรุณาเลือกวันเดินทาง');
});

it('เปลี่ยนวันขาไปแล้วล้างรอบที่เลือกไว้', function () {
    $t = tripAt(koodRoute(), '2026-12-06 11:00');

    atStep2()->set('outDate', '2026-12-06')->call('pickOutbound', $t->id)->assertSet('outTripId', $t->id)
        ->set('outDate', '2026-12-07')->assertSet('outTripId', null);
});

it('ย้อนกลับแล้วค่าที่เลือกไม่หาย', function () {
    $t = tripAt(koodRoute(), '2026-12-06 11:00');

    atStep2(['outPortId' => pid('ท่าเรือตราด')])
        ->set('outDate', '2026-12-06')->call('pickOutbound', $t->id)
        ->set('tripType', 'oneway')->call('next')->assertSet('step', 2)
        ->call('back')->assertSet('step', 1)
        ->assertSet('outIslandId', iid('koh-kood'))->assertSet('retPortId', pid('ท่าเรือตราด'))
        ->assertSet('outDate', '2026-12-06')->assertSet('outTripId', $t->id)->assertSeeHtml('data-state="selected"');
});

it('เที่ยวเดียว: ป้ายขั้น x/4 เหมือนไป-กลับ สีตามหน้าจอ ไม่มีขากลับ', function () {
    $t = tripAt(koodRoute(), '2026-12-06 11:00');

    $c = atStep2(['tripType' => 'oneway'])->assertSee('1/4')
        ->set('outDate', '2026-12-06')->call('pickOutbound', $t->id)
        ->call('next')->assertHasNoErrors()
        ->assertSet('step', 2)->assertSee('2/4')->assertSeeHtml('data-tone="green"')
        ->assertDontSee('รอบเรือขากลับ');

    $c->call('back')->assertSet('step', 1)->assertSet('outTripId', $t->id)->assertSee('1/4');
});

it('หน้าสรุปใช้ปุ่มชำระเงินแยก node จากปุ่มถัดไป และปิดปุ่มระหว่างส่ง', function () {
    $c = atStep2(['tripType' => 'oneway'])->set('outDate', '2026-12-06')
        ->call('pickOutbound', tripAt(koodRoute(), '2026-12-06 11:00')->id)->call('next')->assertSet('step', 2)
        // ขั้นข้อมูลผู้จองครบ 6 หน้าย่อยแล้วจึงถึงหน้าพักของขั้นสรุป
        ->set('contactName', 'ทดสอบ')->set('contactPhone', '0812345678')->set('emergencyPhone', '0898765432')->call('next')
        ->set('contactEmail', 'a@example.test')->set('arrivalBy', 'car')->call('next')
        ->call('next')->set('pet', 'no')->call('next')->call('next')->call('next')
        ->assertHasNoErrors()->assertSet('step', 3);

    // wire:key ต่างจากปุ่มถัดไป เพื่อให้ Livewire เปลี่ยน node ไม่ใช้สถานะของปุ่มเดิมต่อ
    expect($c->html())->toMatch('/<button type="button"(?:[^>"]|"[^"]*")*wire:key="nav-pay"(?:[^>"]|"[^"]*")*x-on:click="[^"]*\$wire\.pay\(\)[^"]*"(?:[^>"]|"[^"]*")*wire:loading\.attr="disabled"/')
        ->not->toContain('wire:key="nav-next"');
});

// ---------- ขั้น 3: วันที่และรอบขากลับ ----------

/** เลือกขาไปรอบ $time ของวันที่ $date แล้ว (ส่วนขากลับแสดงในหน้าเดียวกัน) */
function atStep3(string $date = '2026-12-06', string $time = '11:00', array $set = [])
{
    $c = atStep2($set)->set('outDate', $date)
        ->call('pickOutbound', tripAt(koodRoute(), "$date $time")->id);

    return $c->assertHasNoErrors()->assertSet('step', 1);
}

function koodBack(): Route
{
    return Route::where('origin_port_id', pid('ท่าเรือเกาะกูด'))->where('destination_port_id', pid('ท่าเรือตราด'))->first();
}

it('ส่วนขากลับ แสดงรอบขากลับจริงของเส้นทางขากลับ วันกลับเริ่มต้นเท่ากับวันไปและห้ามเลือกก่อนวันไป', function () {
    atStep3()->assertSee('1/4')->assertSeeHtml('data-tone="green"')
        ->assertSet('retDate', '2026-12-06')->assertSeeHtml('min="2026-12-06"')
        ->assertSee('รอบเรือขากลับ (3 รอบต่อวัน)')->assertSeeInOrder(['10:00', '13:00', '16:00']);
});

it('วันกลับก่อนวันไปถูกปฏิเสธ', function () {
    atStep3()->set('retDate', '2026-12-05')->call('next')
        ->assertHasErrors(['retDate'])->assertSee('วันกลับต้องไม่ก่อนวันไป')->assertSet('step', 1);
});

it('วันเดียวกัน: รอบกลับที่ออกก่อนเรือขาไปถึงเกาะแสดงว่าไม่ทันและเลือกไม่ได้', function () {
    // ขาไป 11:00 ถึงเกาะ 12:10 → กลับ 10:00 ไม่ทัน, 13:00 ทัน
    $early = tripAt(koodBack(), '2026-12-06 10:00');
    $ok = tripAt(koodBack(), '2026-12-06 13:00');

    atStep3()->assertSeeHtml('ออกก่อนเรือขาไปถึง <span class="whitespace-nowrap">(12:10)</span>')
        ->call('pickReturn', $early->id)->assertHasErrors(['retTripId'])->assertSee('รอบกลับต้องออกหลังเรือขาไปถึงเกาะ')->assertSet('retTripId', null)
        ->call('pickReturn', $ok->id)->assertHasNoErrors()->assertSet('retTripId', $ok->id)
        ->call('next')->assertHasNoErrors()->assertSet('step', 2)->assertSee('2/4');
});

it('วันกลับหลังวันไป เลือกรอบเช้าได้ตามปกติ', function () {
    $t = tripAt(koodBack(), '2026-12-08 10:00');

    atStep3()->set('retDate', '2026-12-08')->assertDontSee('ออกก่อนเรือขาไปถึง')
        ->call('pickReturn', $t->id)->assertHasNoErrors()->call('next')->assertSet('step', 2);
});

it('ขากลับใช้เส้นทางที่เลือกเองได้ (ไปเกาะกูด กลับจากเกาะหมากเข้าแหลมงอบ)', function () {
    $makBack = Route::where('origin_port_id', pid('ท่าเรือเกาะหมาก'))->first();
    $t = tripAt($makBack, '2026-12-06 13:30');

    atStep3('2026-12-06', '11:00', ['retIslandId' => iid('koh-mak')])
        ->assertSeeInOrder(['10:30', '13:30', '16:30'])
        ->call('pickReturn', $t->id)->assertHasNoErrors()->assertSet('retTripId', $t->id);
});

it('ขากลับ ต้องเลือกรอบก่อนไปต่อ และรอบเต็มเลือกไม่ได้', function () {
    $full = tripAt(koodBack(), '2026-12-06 16:00');
    $full->update(['seats_taken' => $full->capacity]);

    atStep3()->call('next')->assertHasErrors(['retTripId'])->assertSee('กรุณาเลือกรอบเรือขากลับ')
        ->call('pickReturn', $full->id)->assertHasErrors(['retTripId'])->assertSet('retTripId', null);
});

it('เปลี่ยนรอบขาไปให้ช้าลงให้ช้าลง รอบกลับที่ไม่ทันแล้วถูกล้าง ส่วนรอบที่ยังทันคงไว้', function () {
    $ret13 = tripAt(koodBack(), '2026-12-06 13:00');
    $ret16 = tripAt(koodBack(), '2026-12-06 16:00');

    $c = atStep3()->call('pickReturn', $ret13->id)
        ->call('pickOutbound', tripAt(koodRoute(), '2026-12-06 14:00')->id) // ถึงเกาะ 15:10
        ->assertSet('retTripId', null)
        ->call('pickReturn', $ret16->id)
        ->call('pickOutbound', tripAt(koodRoute(), '2026-12-06 08:00')->id)
        ->assertSet('retTripId', $ret16->id);
});

it('ย้อนจากขั้นข้อมูลผู้จองกลับมาหน้าเลือกรอบ แล้วค่าขากลับไม่หาย', function () {
    $t = tripAt(koodBack(), '2026-12-07 13:00');

    atStep3()->set('retDate', '2026-12-07')->call('pickReturn', $t->id)->call('next')->assertSet('step', 2)
        ->call('back')->assertSet('step', 1)->assertSet('retDate', '2026-12-07')->assertSet('retTripId', $t->id);
});

// ---------- เวลาไทย ----------

it('ใช้เวลาไทยของแอปเสมอ', function () {
    expect(config('app.timezone'))->toBe('Asia/Bangkok')
        ->and(now()->getTimezone()->getName())->toBe('Asia/Bangkok');
});

it('ใกล้เที่ยงคืน 23:50 น.: วันนี้ยังเป็นวันเดิม รอบ 23:40 ออกแล้ว รอบ 23:55 เลือกได้', function () {
    $this->travelTo(Carbon::parse('2026-12-05 23:50', 'Asia/Bangkok')); // = 16:50 UTC วันเดียวกัน
    $late = Trip::create(['route_id' => koodRoute()->id, 'departs_at' => '2026-12-05 23:40', 'arrives_at' => '2026-12-06 00:50', 'price' => 450, 'capacity' => 40]);
    $last = Trip::create(['route_id' => koodRoute()->id, 'departs_at' => '2026-12-05 23:55', 'arrives_at' => '2026-12-06 01:05', 'price' => 450, 'capacity' => 40]);

    atStep2()->assertSet('outDate', '2026-12-05')->assertSeeHtml('min="2026-12-05"')
        ->call('pickOutbound', $late->id)->assertHasErrors(['outTripId'])
        ->call('pickOutbound', $last->id)->assertHasNoErrors()->assertSet('outTripId', $last->id);
});

it('หลังเที่ยงคืน 00:05 น.: วันนี้เป็นวันใหม่ และวันก่อนหน้าถือเป็นวันย้อนหลัง', function () {
    $this->travelTo(Carbon::parse('2026-12-06 00:05', 'Asia/Bangkok')); // = 17:05 UTC ของวันที่ 5

    atStep2()->assertSet('outDate', '2026-12-06')->assertSee('06/12/2026')->assertSeeHtml('min="2026-12-06"')
        ->set('outDate', '2026-12-05')->call('next')
        ->assertHasErrors(['outDate'])->assertSee('เลือกวันเดินทางตั้งแต่วันนี้เป็นต้นไป');
});
