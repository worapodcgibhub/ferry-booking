<?php

use App\Livewire\Home;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Support\FerrySettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * H1: ตารางเรือหน้าแรก (ดูอย่างเดียว) ขาไป/ขากลับ 2 คอลัมน์ เส้นทางอื่นของเกาะซ่อนใต้ปุ่ม
 * ชื่อเกาะ/ท่า/ราคาอ่านจากข้อมูลในฐานข้อมูล ไม่ผูกกับชื่อใน seeder (เทสต์สร้างรอบเองหลังล้างรอบจาก seed)
 */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
    Trip::query()->delete();
});

function hsIsland(string $slug = 'koh-kood'): Island
{
    return Island::where('slug', $slug)->firstOrFail();
}

/** เส้นทางของเกาะ: ['out' => ท่าบนฝั่ง→ท่าเกาะ, 'back' => ท่าเกาะ→ท่าบนฝั่ง] */
function hsRoutes(string $slug = 'koh-kood'): array
{
    $out = Route::where('island_id', hsIsland($slug)->id)->whereHas('origin', fn ($q) => $q->whereNull('island_id'))->firstOrFail();

    return ['out' => $out, 'back' => $out->reverse()];
}

function hsTrip(Route $route, string $when, int $price = 500, int $taken = 0): Trip
{
    $d = Carbon::parse($when, 'Asia/Bangkok');

    return Trip::create([
        'route_id' => $route->id, 'departs_at' => $d, 'arrives_at' => $d->copy()->addMinutes(70),
        'price' => $price, 'capacity' => 40, 'seats_taken' => $taken, 'status' => 'open', 'provider' => 'ทดสอบ',
    ]);
}

/** ท่าบนฝั่งแห่งที่ 2 ของเกาะ พร้อมเส้นทางไป-กลับ */
function hsExtraPort(string $slug = 'koh-kood'): Port
{
    $island = hsIsland($slug);
    $r = hsRoutes($slug);
    $port = Port::create(['name' => 'ท่าสำรองทดสอบ', 'area_id' => $island->area_id]);
    Route::create(['origin_port_id' => $port->id, 'destination_port_id' => $r['out']->destination_port_id, 'island_id' => $island->id, 'duration_minutes' => 50, 'is_active' => true]);
    Route::create(['origin_port_id' => $r['out']->destination_port_id, 'destination_port_id' => $port->id, 'island_id' => $island->id, 'duration_minutes' => 50, 'is_active' => true]);

    return $port;
}

function hsHome(string $slug = 'koh-kood', string $type = 'round')
{
    return Livewire::test(Home::class)->call('selectIsland', $slug)->set('tripType', $type)
        ->set('departDate', '2026-12-06')->set('returnDate', '2026-12-08');
}

function hsSection(string $html): string
{
    $a = strpos($html, 'id="schedule"');
    $b = strpos($html, 'id="ports"');

    return substr($html, $a, $b - $a);
}

it('ตารางเรือแสดงเฉพาะเกาะที่เลือก และไม่มีแท็บเกาะซ้ำเหนือตาราง', function () {
    $kood = hsRoutes('koh-kood');
    $mak = hsRoutes('koh-mak');
    hsTrip($kood['out'], '2026-12-06 08:00');
    hsTrip($mak['out'], '2026-12-06 09:15');

    $c = hsHome('koh-kood', 'oneway')->assertSee($kood['out']->label)->assertSee('08:00')
        ->assertDontSee($mak['out']->label)->assertDontSee('09:15');
    expect(substr_count(hsSection($c->html()), 'selectIsland'))->toBe(0);

    hsHome('koh-mak', 'oneway')->assertSee($mak['out']->label)->assertSee('09:15')->assertDontSee($kood['out']->label);
});

it('ไป-กลับ: 2 คอลัมน์ ซ้ายขาไปวันไป ขวาขากลับวันกลับ แต่ละคอลัมน์เห็นเฉพาะรอบของวันตัวเอง', function () {
    $r = hsRoutes();
    hsTrip($r['out'], '2026-12-06 08:00');
    hsTrip($r['out'], '2026-12-08 07:45'); // วันกลับ แต่เป็นทิศขาไป ต้องไม่โผล่
    hsTrip($r['back'], '2026-12-08 13:30');
    hsTrip($r['back'], '2026-12-06 14:10'); // วันไป แต่เป็นทิศขากลับ ต้องไม่โผล่

    $html = hsHome()->html();
    $s = hsSection($html);
    expect($s)->toContain('data-schedule-col="out"')->toContain('data-schedule-col="back"');
    expect(strpos($s, 'data-schedule-col="out"'))->toBeLessThan(strpos($s, 'data-schedule-col="back"'));
    [$outCol, $backCol] = explode('data-schedule-col="back"', $s) + [1 => ''];
    expect($outCol)->toContain('08:00')->toContain(date_numeric('2026-12-06'))->not->toContain('07:45')->not->toContain('13:30')
        ->and($backCol)->toContain('13:30')->toContain(date_numeric('2026-12-08'))->not->toContain('14:10')->not->toContain('08:00');
});

it('เที่ยวเดียว: มีเฉพาะคอลัมน์ขาไป ไม่มีคอลัมน์ขากลับ', function () {
    $r = hsRoutes();
    hsTrip($r['out'], '2026-12-06 08:00');
    hsTrip($r['back'], '2026-12-08 13:30');

    $s = hsSection(hsHome('koh-kood', 'oneway')->html());
    expect($s)->toContain('data-schedule-col="out"')->not->toContain('data-schedule-col="back"')->not->toContain('13:30');
});

it('วันที่เลือกไม่มีรอบ: แสดง "ไม่มีรอบ" และไม่ข้ามไปวันถัดไป', function () {
    $r = hsRoutes();
    hsTrip($r['out'], '2026-12-07 07:15'); // วันถัดไปที่มีรอบ
    hsTrip($r['back'], '2026-12-09 16:20');

    $c = hsHome()->assertSee('ไม่มีรอบ')->assertDontSee('07:15')->assertDontSee('16:20');
    expect(substr_count($c->html(), 'data-no-trips'))->toBe(2);
});

it('รอบที่ออกไปแล้ววันนี้และรอบที่ปิดขายไม่แสดง', function () {
    $r = hsRoutes();
    hsTrip($r['out'], '2026-12-05 08:00'); // เลยเวลาแล้ว (ตอนนี้ 09:00)
    hsTrip($r['out'], '2026-12-05 15:00');
    $closed = hsTrip($r['out'], '2026-12-05 18:00');
    $closed->update(['status' => 'closed']);

    Livewire::test(Home::class)->call('selectIsland', 'koh-kood')->set('tripType', 'oneway')->set('departDate', '2026-12-05')
        ->assertDontSee('08:00')->assertSee('15:00')->assertDontSee('18:00');
});

it('เส้นทางของท่าอื่นซ่อนใต้ปุ่ม (N) กดแล้วจึงแสดง และกดอีกครั้งซ่อน', function () {
    $r = hsRoutes();
    hsTrip($r['out'], '2026-12-06 08:00');
    $extra = hsExtraPort();
    $other = Route::where('origin_port_id', $extra->id)->firstOrFail();
    hsTrip($other, '2026-12-06 09:40');

    $island = hsIsland();
    $c = hsHome();
    // ชื่อท่าสำรองโผล่ที่ช่องค้นหา/คู่มือท่าเรือได้ จึงตรวจเฉพาะส่วนตารางเรือ
    $s = hsSection($c->html());
    expect($s)->not->toContain($extra->name)->not->toContain('09:40')->toContain('ดูเส้นทางอื่นของ'.$island->name.' (2)'); // ไป 1 + กลับ 1

    $c->call('toggleOtherRoutes');
    $s = hsSection($c->html());
    expect($s)->toContain($extra->name)->toContain('09:40')->toContain('ซ่อนเส้นทางอื่น')
        ->and(substr_count($s, 'data-other-route>'))->toBe(2);

    $s = hsSection($c->call('toggleOtherRoutes')->html());
    expect($s)->not->toContain($extra->name)->not->toContain('09:40');
});

it('เส้นทางที่ตรงกับที่ค้นหาอยู่ด้านบน แม้ท่าอื่นมีรอบก่อนหน้า และสลับเกาะแล้วปุ่มถูกพับ', function () {
    $r = hsRoutes();
    hsTrip($r['out'], '2026-12-06 10:00');
    $extra = hsExtraPort();
    hsTrip(Route::where('origin_port_id', $extra->id)->firstOrFail(), '2026-12-06 06:00');

    $c = hsHome()->call('toggleOtherRoutes');
    $s = hsSection($c->html());
    expect(strpos($s, $r['out']->label))->toBeLessThan(strpos($s, $extra->name));

    $c->call('selectIsland', 'koh-mak')->assertSet('showOtherRoutes', false);
});

it('เกาะที่มีท่าเดียวไม่มีปุ่ม "ดูเส้นทางอื่น"', function () {
    hsTrip(hsRoutes()['out'], '2026-12-06 08:00');

    expect(hsSection(hsHome()->html()))->not->toContain('data-other-routes-toggle')->not->toContain('ดูเส้นทางอื่น');
});

it('ราคาเด็ก: ใช้ routes.child_price ถ้าเป็น null เท่าราคาผู้ใหญ่ของรอบนั้น', function () {
    $r = hsRoutes();
    $r['out']->update(['child_price' => 320]);
    $r['back']->update(['child_price' => null]);
    hsTrip($r['out'], '2026-12-06 08:00', 520);
    hsTrip($r['back'], '2026-12-08 13:00', 560);

    $s = hsSection(hsHome()->html());
    [$outCol, $backCol] = explode('data-schedule-col="back"', $s);
    expect($outCol)->toMatch('/data-child-price>320</')->toContain('520')
        ->and($backCol)->toMatch('/data-child-price>560</');
});

it('ตารางแสดงเวลาออก ที่ว่าง (หรือ เต็ม) ราคาผู้ใหญ่ และช่วงอายุเด็กจากการตั้งค่า', function () {
    $r = hsRoutes();
    hsTrip($r['out'], '2026-12-06 08:00', 500, 3);   // เหลือ 37
    hsTrip($r['out'], '2026-12-06 11:00', 500, 40);  // เต็ม

    hsHome('koh-kood', 'oneway')->assertSeeHtml('เหลือ 37 <span class="max-md:hidden">ที่</span>')->assertSee('เต็ม')->assertSeeHtml('>5–11 ปี</span>');  // หัวคอลัมน์เด็ก: "เด็ก" + ช่วงอายุเป็น span แยก (มือถือขึ้นบรรทัดเล็กใต้คำว่าเด็ก)

    FerrySettings::setChildChargeStartAge(3);
    hsHome('koh-kood', 'oneway')->assertSeeHtml('>3–11 ปี</span>')->assertSee('เด็ก 0–2 ปี ฟรี');
});

it('ข้อความเด็กฟรีแสดงครั้งเดียวต่อเส้นทาง ไม่อยู่ในแถวรอบ', function () {
    $r = hsRoutes();
    hsTrip($r['out'], '2026-12-06 08:00');
    hsTrip($r['out'], '2026-12-06 11:00');
    hsTrip($r['back'], '2026-12-08 13:00');
    hsTrip($r['back'], '2026-12-08 15:00');

    $s = hsSection(hsHome()->html());
    expect(substr_count($s, 'data-free-note'))->toBe(2)->and(substr_count($s, 'data-trip-row'))->toBe(4)
        ->and(substr_count($s, 'เด็ก 0–4 ปี ฟรี'))->toBe(2);
});

it('อายุเริ่มเก็บเงินเกินอายุเด็ก (เด็กฟรีทุกอายุ): ไม่มีคอลัมน์ราคาเด็ก', function () {
    hsTrip(hsRoutes()['out'], '2026-12-06 08:00');
    FerrySettings::setChildChargeStartAge(FerrySettings::maxChildChargeStartAge());

    $s = hsSection(hsHome('koh-kood', 'oneway')->html());
    expect($s)->not->toContain('data-child-price')->toContain('data-free-note');
});

it('ตารางเรือดูอย่างเดียว: ไม่มีลิงก์หรือปุ่มจองในตาราง (ปุ่มเดียวคือปุ่มดูเส้นทางอื่น)', function () {
    $r = hsRoutes();
    hsTrip($r['out'], '2026-12-06 08:00');
    hsTrip($r['back'], '2026-12-08 13:00');
    hsExtraPort();

    $s = hsSection(hsHome()->call('toggleOtherRoutes')->html());
    expect($s)->not->toContain('<a ')->not->toContain('href=')->not->toContain('/reserve')->not->toContain('type="submit"')
        ->and(preg_match_all('/<button\b/', $s))->toBe(1)
        ->and($s)->not->toContain('จองตั๋ว');
});

it('ดึงรอบทุกเส้นทางด้วย query เดียว (ไม่ N+1) แม้เปิดดูเส้นทางอื่น', function () {
    $r = hsRoutes();
    hsTrip($r['out'], '2026-12-06 08:00');
    hsTrip($r['back'], '2026-12-08 13:00');
    $extra = hsExtraPort();
    hsTrip(Route::where('origin_port_id', $extra->id)->firstOrFail(), '2026-12-06 09:40');

    $c = hsHome();
    DB::enableQueryLog();
    $c->call('toggleOtherRoutes');
    $tripQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "trips"') && str_contains($q['query'], '"route_id" in'));
    DB::disableQueryLog();

    expect($tripQueries)->toHaveCount(1);
});

it('ชื่อท่าในตารางมาจากข้อมูลในฐานข้อมูล: เปลี่ยนชื่อท่าแล้วตารางเปลี่ยนตาม', function () {
    $r = hsRoutes();
    hsTrip($r['out'], '2026-12-06 08:00');
    Port::find($r['out']->origin_port_id)->update(['name' => 'ท่าชื่อใหม่ทดสอบ']);

    hsHome('koh-kood', 'oneway')->assertSee('ท่าชื่อใหม่ทดสอบ');
});
