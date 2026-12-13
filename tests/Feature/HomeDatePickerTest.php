<?php

use App\Livewire\Home;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * H3: ช่องวันที่แบบไทยบนหน้าแรก (x-ui.date-picker) เทสต์ฝั่งเซิร์ฟเวอร์: ค่าที่เก็บ/ส่งยังเป็น ISO ค.ศ.
 * ส่วนการทำงานของปฏิทินในเบราว์เซอร์ (เปิด/ปิด วันที่เลือกไม่ได้ ช่วงไป-กลับ คีย์บอร์ด) ตรวจด้วย Playwright
 */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok')); // เสาร์
    $this->seed(DatabaseSeeder::class);
});

/** ข้อความบนปุ่มของช่องวันที่ (data-date-picker=ชื่อ property) */
function dpText(string $html, string $model): ?string
{
    return preg_match('/data-date-picker="'.$model.'".*?<span data-date-text[^>]*>([^<]*)<\/span>/s', $html, $m) ? trim($m[1]) : null;
}

function dpIso(string $html, string $model): ?string
{
    return preg_match('/data-date-picker="'.$model.'".*?data-iso="([^"]*)"/s', $html, $m) ? $m[1] : null;
}

it('แสดงวันที่ตัวเลข วัน/เดือน/ปี ค.ศ. แต่ค่าใน Livewire และปุ่มยังเป็น ISO ค.ศ.', function () {
    $c = Livewire::test(Home::class)->set('tripType', 'round')->set('departDate', '2026-12-18')->set('returnDate', '2026-12-21');

    $c->assertSet('departDate', '2026-12-18')->assertSet('returnDate', '2026-12-21');
    $html = $c->html();
    expect(dpText($html, 'departDate'))->toBe('18/12/2026')->and(dpIso($html, 'departDate'))->toBe('2026-12-18')
        ->and(dpText($html, 'returnDate'))->toBe('21/12/2026')->and(dpIso($html, 'returnDate'))->toBe('2026-12-21');
});

it('date_numeric เติมศูนย์ วัน/เดือน/ปี ค.ศ. ข้ามปีถูกต้อง', function () {
    expect(date_numeric('2026-12-13'))->toBe('13/12/2026')
        ->and(date_numeric('2027-01-05'))->toBe('05/01/2027')
        ->and(date_numeric(Carbon::parse('2026-02-09')))->toBe('09/02/2026')
        ->and(date_numeric(null))->toBe('-')
        ->and(thai_weekdays()[4])->toBe('วันพฤหัสบดี');
});

it('ปุ่มวันที่เติมศูนย์ และหัวเดือนเป็นตัวเลข เดือน/ปี', function () {
    $html = Livewire::test(Home::class)->set('tripType', 'round')->set('departDate', '2026-12-13')->set('returnDate', '2027-01-05')->html();
    expect(dpText($html, 'departDate'))->toBe('13/12/2026')->and(dpText($html, 'returnDate'))->toBe('05/01/2027')
        ->and($html)->toContain("pad(vm + 1) + '/' + vy");
    // หัวเดือนในปฏิทินไม่มีชื่อเดือนไทย/พ.ศ. (ส่วนอื่นของหน้า เช่น หัวตารางเรือใช้ date_numeric เช่นกัน)
    expect($html)->not->toContain('months[vm]')->not->toContain('vy + 543');
});

it('ปฏิทินมีหัววันในสัปดาห์ Su Mo Tu We Th Fr Sa และตั้งวันขั้นต่ำ/เพดานตามกติกาเดิม', function () {
    $html = Livewire::test(Home::class)->html();
    expect($html)->toMatch('/Su<\/span><span[^>]*>Mo<\/span><span[^>]*>Tu<\/span><span[^>]*>We<\/span><span[^>]*>Th<\/span><span[^>]*>Fr<\/span><span[^>]*>Sa/');

    // วันขั้นต่ำ = วันนี้ (เหมือน min เดิมของ input) เพดาน = booking_max_advance_days เหมือนที่ /reserve ใช้
    $max = today()->addDays((int) config('ferry.booking_max_advance_days'))->toDateString();
    expect($html)->toMatch('/min: [^,]*2026-12-05/')->toMatch('/max: [^,]*'.$max.'/');
});

it('วันก่อนวันขั้นต่ำเลือกไม่ได้: ส่งวันที่ผ่านมาแล้วค้นหาไม่ผ่านและไม่ไป /reserve', function () {
    Livewire::test(Home::class)->set('tripType', 'oneway')->set('departDate', '2026-12-04')->call('search')
        ->assertHasErrors(['departDate'])->assertNoRedirect();
});

it('วันกลับก่อนวันไปไม่ผ่านการตรวจ', function () {
    Livewire::test(Home::class)->set('tripType', 'round')->set('departDate', '2026-12-10')->set('returnDate', '2026-12-10')
        ->set('returnDate', '2026-12-09')->call('search')->assertHasErrors(['returnDate']);
});

it('เลือกวันไปหลังวันกลับ: วันกลับเลื่อนตามเป็นวันไป+1 (ยังเป็น ISO)', function () {
    $c = Livewire::test(Home::class)->set('tripType', 'round')->set('departDate', '2026-12-08')->set('returnDate', '2026-12-09')
        ->set('departDate', '2026-12-20');
    $c->assertSet('returnDate', '2026-12-21');
    expect(dpText($c->html(), 'returnDate'))->toBe('21/12/2026')->and(dpIso($c->html(), 'returnDate'))->toBe('2026-12-21');

    // แตะวันกลับเองแล้ว (ไกลกว่า) ไม่ถูกเขียนทับเมื่อเลื่อนวันไปแต่ยังไม่เกิน
    $c->set('returnDate', '2026-12-30')->set('departDate', '2026-12-22')->assertSet('returnDate', '2026-12-30');
});

it('ช่องวันกลับรู้วันไป (เปิดที่เดือนของวันไป ก่อนวันไปเลือกไม่ได้ แสดงช่วงไป–กลับ) ช่องวันไปรู้วันกลับ', function () {
    $html = Livewire::test(Home::class)->set('tripType', 'round')->html();
    $back = substr($html, strpos($html, 'data-date-picker="returnDate"'));
    $out = substr($html, strpos($html, 'data-date-picker="departDate"'), strpos($html, 'data-date-picker="returnDate"') - strpos($html, 'data-date-picker="departDate"'));
    expect($back)->toMatch('/startModel: [^,]*departDate/')->and($out)->toMatch('/endModel: [^,]*returnDate/');
});

it('เที่ยวเดียว: ไม่มีช่องวันกลับ และช่องวันไปไม่มีช่วงไป–กลับ', function () {
    $html = Livewire::test(Home::class)->set('tripType', 'oneway')->html();
    expect($html)->not->toContain('data-date-picker="returnDate"')->toContain('data-date-picker="departDate"')
        ->and($html)->not->toMatch('/endModel: [^,]*returnDate/');
});

it('ส่งไป /reserve ด้วยพารามิเตอร์และค่า ISO เดิมทุกอย่าง', function () {
    $c = Livewire::test(Home::class)->set('tripType', 'round')->set('departDate', '2026-12-18')->set('returnDate', '2026-12-21')->call('search');
    $url = $c->effects['redirect'];
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    expect($q['date'])->toBe('2026-12-18')->and($q['ret'])->toBe('2026-12-21')->and($q['type'])->toBe('round')
        ->and(array_keys($q))->toContain('origin', 'dest', 'adults');
});

// ---------- ฝั่งเซิร์ฟเวอร์ปฏิเสธค่าที่ปฏิทินกันไว้ให้ (ยิงตรงเข้า Livewire) ----------

/** วันสุดท้ายที่จองได้ จุดเดียวกับที่ /reserve ใช้ */
function dpLast(): string
{
    return \App\Support\ReserveSearch::lastBookableDate()->toDateString();
}

function dpSearch(string $depart, string $return, string $type = 'round')
{
    return Livewire::test(Home::class)->set('tripType', $type)->set('departDate', $depart)->set('returnDate', $return)->call('search');
}

it('วันสุดท้ายที่จองได้ใช้ค่าเดียวกับ /reserve (booking_max_advance_days) และวันนั้นยังผ่าน', function () {
    expect(dpLast())->toBe(today()->addDays((int) config('ferry.booking_max_advance_days'))->toDateString());

    $c = dpSearch(dpLast(), dpLast())->assertHasNoErrors()->assertRedirect();
    parse_str((string) parse_url($c->effects['redirect'], PHP_URL_QUERY), $q);
    expect($q['date'])->toBe(dpLast())->and($q['ret'])->toBe(dpLast());
});

it('วันไปเกินเพดานจองล่วงหน้า: ไม่ส่งไป /reserve และมีข้อความใต้ช่องวันไป', function () {
    $over = Carbon::parse(dpLast())->addDay()->toDateString();
    $c = dpSearch($over, Carbon::parse($over)->addDay()->toDateString())->assertHasErrors(['departDate' => 'before_or_equal'])->assertNoRedirect();

    $html = $c->html();
    $msg = 'จองล่วงหน้าได้ไม่เกิน '.config('ferry.booking_max_advance_days').' วัน (ถึง '.date_numeric(dpLast()).')';
    expect($html)->toContain($msg)->and(strpos($html, $msg))->toBeGreaterThan(strpos($html, 'data-date-picker="departDate"'))
        ->and(strpos($html, $msg))->toBeLessThan(strpos($html, 'data-date-picker="returnDate"'));
});

it('วันกลับเกินเพดานจองล่วงหน้า: ไม่ส่งไป /reserve และมีข้อความใต้ช่องวันกลับ', function () {
    $over = Carbon::parse(dpLast())->addDay()->toDateString();
    $c = dpSearch(dpLast(), $over)->assertHasErrors(['returnDate' => 'before_or_equal'])->assertHasNoErrors('departDate')->assertNoRedirect();

    $html = $c->html();
    $msg = 'จองล่วงหน้าได้ไม่เกิน '.config('ferry.booking_max_advance_days').' วัน';
    expect(strpos($html, $msg))->toBeGreaterThan(strpos($html, 'data-date-picker="returnDate"'));
});

it('รูปแบบวันที่ไม่เติมศูนย์ 2026-12-9 ถูกปฏิเสธ (ไม่ปล่อยไปให้ /reserve เด้งกลับเงียบๆ)', function () {
    $c = dpSearch('2026-12-9', '2026-12-12')->assertHasErrors(['departDate'])->assertNoRedirect();
    expect($c->html())->toContain('รูปแบบวันที่ไม่ถูกต้อง กรุณาเลือกวันจากปฏิทิน');
    dpSearch('2026-12-10', '2026-12-2')->assertHasErrors(['returnDate'])->assertNoRedirect();
});

it('รูปแบบวันที่ 12/25/2026 ถูกปฏิเสธทั้งวันไปและวันกลับ (ไม่ใช่แค่วันกลับ)', function () {
    dpSearch('12/25/2026', '2026-12-30')->assertHasErrors(['departDate'])->assertNoRedirect();
    dpSearch('2026-12-10', '12/25/2026')->assertHasErrors(['returnDate'])->assertNoRedirect();
    dpSearch('2026-02-31', '2026-12-30')->assertHasErrors(['departDate'])->assertNoRedirect(); // วันที่ที่ไม่มีจริง
});

it('ค่า ISO ที่ถูกต้อง (รวมเที่ยวเดียวที่ไม่มีวันกลับ) ยังผ่านเหมือนเดิม และเที่ยวเดียวไม่ตรวจวันกลับ', function () {
    dpSearch('2026-12-10', '2026-12-12')->assertHasNoErrors()->assertRedirect();
    dpSearch('2026-12-10', 'ไม่ใช่วันที่', 'oneway')->assertHasNoErrors()->assertRedirect();
});

it('datetime_numeric: dd/mm/yyyy HH:mm เติมศูนย์ ข้ามปี null และเขตเวลา Asia/Bangkok รอบเที่ยงคืน UTC', function () {
    expect(datetime_numeric('2026-12-13 09:05'))->toBe('13/12/2026 09:05')
        ->and(datetime_numeric('2027-01-05 00:00'))->toBe('05/01/2027 00:00')
        ->and(datetime_numeric(Carbon::parse('2026-12-31 23:59', 'Asia/Bangkok')))->toBe('31/12/2026 23:59')
        ->and(datetime_numeric(null))->toBe('-')
        ->and(datetime_numeric(''))->toBe('-');
    // 17:30 UTC ของวันที่ 5 = 00:30 ของวันที่ 6 เวลาไทย (เวลาจากฐานข้อมูลเป็น UTC → แสดงตามเขตเวลาแอป)
    $utc = Carbon::parse('2026-12-05 17:30:00', 'UTC')->setTimezone(config('app.timezone'));
    expect(config('app.timezone'))->toBe('Asia/Bangkok')
        ->and(datetime_numeric($utc))->toBe('06/12/2026 00:30')
        ->and(date_numeric($utc))->toBe('06/12/2026')
        ->and(date_numeric('2026-12-05 16:59:59'))->toBe('05/12/2026');
});

it('ไม่มี helper วันที่ไทย/พ.ศ. หลงเหลือ', function () {
    expect(function_exists('thai_date'))->toBeFalse()->and(function_exists('thai_datetime'))->toBeFalse();
});
