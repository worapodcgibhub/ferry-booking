<?php

use App\Livewire\Home;
use App\Models\Port;
use App\Models\Route;
use App\Support\ReserveSearch;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * H6: ค่าเริ่มต้นเมื่อเข้าเว็บใหม่ (query อ่านครั้งเดียวแล้วหน้าเว็บล้างออกจาก URL) และวันกลับตามวันไป +1
 * การล้าง URL จริง / F5 / ปุ่มย้อนกลับ ตรวจด้วย Playwright (ferry-work/tests/h6-reset.cjs)
 */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

function h6Route(): Route
{
    return Route::where('origin_port_id', Port::where('name', 'ท่าเรือตราด')->value('id'))
        ->where('destination_port_id', Port::where('name', 'ท่าเรือเกาะกูด')->value('id'))->firstOrFail();
}

/** query แบบที่ปุ่ม "แก้ไข" ของ /reserve ส่งกลับมา */
function h6Query(array $extra = []): array
{
    $r = h6Route();

    return array_merge(['origin' => (string) $r->origin_port_id, 'dest' => (string) $r->destination_port_id, 'type' => 'round',
        'date' => '2026-12-10', 'ret' => '2026-12-12', 'adults' => '2', 'children' => '2', 'ages' => '3,1', 'buy' => '0'], $extra);
}

// ---------- วันกลับตามวันไป ----------

it('ยังไม่แตะวันกลับ: เปลี่ยนวันไปกี่ครั้งก็ได้ วันกลับ = วันไป+1 ทุกครั้ง (รวมเลื่อนให้เร็วขึ้น)', function () {
    $c = Livewire::test(Home::class)->assertSet('returnTouched', false);
    foreach (['2026-12-20' => '2026-12-21', '2026-12-08' => '2026-12-09', '2026-12-15' => '2026-12-16', '2026-12-06' => '2026-12-07'] as $out => $back) {
        $c->set('departDate', $out)->assertSet('returnDate', $back)->assertSet('returnTouched', false);
    }
});

it('ยังไม่แตะวันกลับ: วันไป+1 เกินวันสุดท้ายที่จองได้ ใช้วันสุดท้ายที่จองได้', function () {
    $last = ReserveSearch::lastBookableDate()->toDateString();
    Livewire::test(Home::class)->set('departDate', $last)->assertSet('returnDate', $last)
        ->call('search')->assertHasNoErrors()->assertRedirect();
});

it('เลือกวันกลับเองแล้ว: เลื่อนวันไปให้เร็วขึ้นวันกลับคงเดิม เลื่อนวันไปเลยวันกลับ วันกลับขยับเป็นวันไป+1 (กฎเดิม)', function () {
    $c = Livewire::test(Home::class)->set('departDate', '2026-12-10')->set('returnDate', '2026-12-15')->assertSet('returnTouched', true);
    $c->set('departDate', '2026-12-07')->assertSet('returnDate', '2026-12-15');
    $c->set('departDate', '2026-12-14')->assertSet('returnDate', '2026-12-15');
    $c->set('departDate', '2026-12-18')->assertSet('returnDate', '2026-12-19');
});

it('มาจากปุ่ม "แก้ไข" ที่มีวันกลับ: นับว่าเลือกวันกลับแล้ว เลื่อนวันไปให้เร็วขึ้นวันกลับคงเดิม', function () {
    Livewire::withQueryParams(h6Query())->test(Home::class)
        ->assertSet('returnTouched', true)->assertSet('returnDate', '2026-12-12')
        ->set('departDate', '2026-12-07')->assertSet('returnDate', '2026-12-12');
});

it('เที่ยวเดียว: ไม่มีช่องวันกลับ และเปลี่ยนวันไปไม่แตะวันกลับ', function () {
    $c = Livewire::test(Home::class)->set('tripType', 'oneway');
    $before = $c->get('returnDate');
    $c->set('departDate', '2026-12-20')->assertSet('returnDate', $before);
    expect($c->html())->not->toContain('data-date-picker="returnDate"');
});

// ---------- query อ่านครั้งเดียว ----------

it('มาจาก "แก้ไข": ค่าเดิมกลับมาครบทุกช่องรวมอายุเด็กและการติ๊กซื้อที่นั่ง', function () {
    $r = h6Route();
    Livewire::withQueryParams(h6Query())->test(Home::class)
        ->assertSet('originId', $r->origin_port_id)->assertSet('destinationId', $r->destination_port_id)
        ->assertSet('tripType', 'round')->assertSet('departDate', '2026-12-10')->assertSet('returnDate', '2026-12-12')
        ->assertSet('adults', 2)->assertSet('children', 2)->assertSet('childAges', ['3', '1'])->assertSet('childBuy', [0 => true]);
});

it('หน้าแรกมีสคริปต์ล้าง query ออกจาก URL หลังโหลด โดยเก็บ ?island ไว้ และไม่ใช้ storage/cookie', function () {
    $html = Livewire::withQueryParams(h6Query())->test(Home::class)->html();
    expect($html)->toContain("history.replaceState(history.state, '', u.pathname + u.search + u.hash)")
        ->toContain("filter(k => k !== 'island')")
        ->not->toContain('localStorage')->not->toContain('sessionStorage')->not->toContain('document.cookie');
    // กันเบราว์เซอร์คืนค่าฟอร์มเองตอน F5
    expect($html)->toMatch('/<form wire:submit="search" autocomplete="off"/');
});

it('เข้าใหม่ไม่มี query: ค่าเริ่มต้นเดิมของระบบ (ผู้ใหญ่ 2 เด็ก 0 ไป-กลับ วันไป = วันแรกที่มีรอบ วันกลับ = +1 ยังไม่แตะวันกลับ)', function () {
    $c = Livewire::test(Home::class);
    $c->assertSet('adults', 2)->assertSet('children', 0)->assertSet('childAges', [])->assertSet('childBuy', [])
        ->assertSet('tripType', 'round')->assertSet('returnTouched', false);
    expect($c->get('returnDate'))->toBe(Carbon::parse($c->get('departDate'))->addDay()->toDateString());
    // ไม่มีคุกกี้หรือ session ของค่าค้นหาเพิ่ม: การเปิดครั้งที่สองหลังค้นหาได้ค่าเริ่มต้นเหมือนเดิม
    Livewire::withQueryParams(h6Query())->test(Home::class)->call('search');
    Livewire::withQueryParams([])->test(Home::class)->assertSet('adults', 2)->assertSet('children', 0)->assertSet('returnTouched', false);
});

it('ลิงก์ที่มี query วันที่ผิด/ผ่านมาแล้ว/เกินเพดาน ยังถูกปฏิเสธ (ได้ค่าเริ่มต้น ไม่เติมค่าใดจาก query)', function (array $extra) {
    $c = Livewire::withQueryParams(h6Query($extra))->test(Home::class);
    $c->assertSet('adults', 2)->assertSet('children', 0)->assertSet('childBuy', [])->assertSet('returnTouched', false);
    expect($c->get('departDate'))->not->toBe($extra['date'] ?? '2026-12-10');
})->with([
    'รูปแบบผิด' => [['date' => '10/12/2026']],
    'ไม่เติมศูนย์' => [['date' => '2026-12-9']],
    'ผ่านมาแล้ว' => [['date' => '2026-12-04']],
    'เกินเพดานจองล่วงหน้า' => [['date' => '2027-12-01', 'ret' => '2027-12-02']],
    'วันกลับก่อนวันไป' => [['ret' => '2026-12-09']],
]);

it('การตรวจวันที่ตอนค้นหา (H3) ยังทำงานพร้อมข้อความเดิม', function () {
    Livewire::test(Home::class)->set('departDate', '2026-12-04')->call('search')
        ->assertHasErrors(['departDate'])->assertSee('เลือกวันเดินทางตั้งแต่วันนี้เป็นต้นไป')->assertNoRedirect();
    Livewire::test(Home::class)->set('departDate', '12/25/2026')->call('search')
        ->assertHasErrors(['departDate'])->assertSee('รูปแบบวันที่ไม่ถูกต้อง กรุณาเลือกวันจากปฏิทิน');
});
