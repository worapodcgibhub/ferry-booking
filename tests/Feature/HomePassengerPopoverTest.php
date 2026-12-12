<?php

use App\Livewire\Home;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/* H4: ตัวเลือกผู้โดยสารหน้าแรกเป็น popover/bottom sheet (ฝั่งเซิร์ฟเวอร์) พฤติกรรมเปิด/ปิดตอน re-render ตรวจด้วย Playwright */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

function paxSummary(string $html): ?string
{
    return preg_match('/<span[^>]*data-passengers-summary[^>]*>(.*?)<\/span>/s', $html, $m) ? trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/<!--.*?-->/s', '', $m[1])))) : null;
}

it('ปุ่มสรุปตอนปิด: ผู้ใหญ่ 2 (ค่าเริ่มต้น) / ผู้ใหญ่ 3 · เด็ก 1', function () {
    $c = Livewire::test(Home::class);
    expect(paxSummary($c->html()))->toBe('ผู้ใหญ่ 2');
    $c->call('addAdult')->call('addChild');
    expect(paxSummary($c->html()))->toBe('ผู้ใหญ่ 3 · เด็ก 1');
});

it('เนื้อหาอยู่ใน DOM ตลอด (x-show) ในกล่อง dialog ของ popover-sheet และคำอธิบายอายุอยู่ใต้ชื่อ ไม่ใช่ข้างปุ่ม', function () {
    $html = Livewire::test(Home::class)->call('addChild')->html();
    expect($html)->toContain('role="dialog"')->toContain('data-adults')->toContain('data-children')->toContain('data-child-group');
    // คำอธิบายอยู่ใน div ถัดจากชื่อภายใน block เดียวกับชื่อ (ก่อนกลุ่มปุ่ม − +)
    expect($html)->toMatch('/font-bold text-navy">ผู้ใหญ่<\/div>\s*<div class="whitespace-nowrap[^"]*">อายุ \d+ ปีขึ้นไป<\/div>\s*<\/div>\s*<div class="flex shrink-0/')
        ->toMatch('/font-bold text-navy">เด็ก<\/div>\s*<div class="whitespace-nowrap[^"]*">อายุไม่เกิน \d+ ปี<\/div>\s*<\/div>\s*<div class="flex shrink-0/');
});

it('อายุเด็ก ช่องติ๊กซื้อที่นั่ง และข้อความเด็กฟรี อยู่ในกลุ่มเดียวกัน (data-child-group)', function () {
    $html = Livewire::test(Home::class)->call('addAdult')->call('addChild')->set('childAges.0', '2')->html();
    $start = strpos($html, 'data-child-group');
    $end = strpos($html, '</x-ui', $start) ?: strpos($html, 'role="alert"', $start) ?: strlen($html);
    $group = substr($html, $start, 6000);
    expect($start)->not->toBeFalse()
        ->and($group)->toContain('id="child-age-0"')->toContain('data-buy-seat')->toContain('data-child-rule');
});

it('error ผู้โดยสารแสดงนอกกล่อง (ปุ่มเป็นสีแดง) เมื่ออายุเด็กยังไม่เลือก', function () {
    $c = Livewire::test(Home::class)->call('addChild')->call('search')->assertHasErrors(['childAges.0']);
    expect($c->html())->toContain('เลือกอายุเด็กให้ครบทุกคน')->toContain('border-red-500');
});

it('ช่องอายุเด็กส่งค่าไปเซิร์ฟเวอร์ทันที (wire:model.live) เพื่อให้ช่องติ๊กซื้อที่นั่งโผล่โดยไม่ต้องรอคำขอถัดไป', function () {
    $html = Livewire::test(Home::class)->call('addChild')->call('addChild')->call('addChild')->html();
    foreach ([0, 1, 2] as $i) {
        expect($html)->toContain('wire:model.live="childAges.'.$i.'"')
            ->and($html)->not->toMatch('/wire:model="childAges\.'.$i.'"/');
    }
});

it('เลือกอายุเด็กเล็กแล้วช่องติ๊กโผล่ในการ render ครั้งนั้นเลย (1-3 คน) อายุ 9 ไม่มีช่องติ๊ก', function () {
    foreach ([1, 2, 3] as $n) {
        $c = Livewire::test(Home::class);
        for ($k = 0; $k < $n; $k++) {
            $c->call('addChild');
        }
        for ($k = 0; $k < $n; $k++) {
            $c->set("childAges.$k", '3');
        }
        preg_match_all('/data-buy-seat="(\w+)"/', $c->html(), $m);
        expect($m[1])->toBe(array_slice(['lap', 'lap', 'auto'], 0, $n));
    }
    $c = Livewire::test(Home::class)->call('addChild')->set('childAges.0', '9');
    expect($c->html())->not->toContain('data-buy-seat');
});

/** ช่องติ๊กรายคน: [status, มีเครื่องหมายถูก+ข้อความล็อก, wire:key] เรียงตามเด็ก */
function paxBuyBoxes(string $html): array
{
    preg_match_all('/<label[^>]*data-buy-seat="(\w+)"[^>]*wire:key="(buy-\d+-\w+)"[^>]*>(.*?)<\/label>/s', $html, $m, PREG_SET_ORDER);

    return array_map(fn ($x) => [$x[1], str_contains($x[3], 'data-buy-locked-mark') && str_contains($x[3], 'ต้องซื้อที่นั่ง (ผู้ใหญ่ 1 คนดูแลเด็กเล็กได้ 1 คน)'), $x[2]], $m);
}

function paxHome(int $adults, array $ages)
{
    $c = Livewire::test(Home::class);
    while ($c->get('adults') > $adults) {
        $c->call('removeAdult');
    }
    while ($c->get('adults') < $adults) {
        $c->call('addAdult');
    }
    foreach ($ages as $i => $age) {
        $c->call('addChild')->set("childAges.$i", (string) $age);
    }

    return $c;
}

it('ช่องที่ล็อก: checked disabled มีเครื่องหมายถูกและข้อความในช่องเอง และ wire:key ต่างจากช่องที่ติ๊กเองได้ (กัน morph ทับแล้วไม่ติ๊ก)', function () {
    $c = paxHome(1, [3, 1]);
    expect(paxBuyBoxes($c->html()))->toBe([['auto', true, 'buy-0-locked'], ['lap', false, 'buy-1-own']]);
    expect($c->html())->toMatch('/<input type="checkbox" checked disabled[^>]*aria-describedby="child-care-hint buy-note-0"/')
        ->and($c->get('childBuy'))->toBe([]);   // ช่องล็อกไม่ผูกกับ state

    // (ก) ติ๊กคนที่ 2 เอง: ผู้ใหญ่ 1 ดูแลคนที่ 1 ได้แล้ว คนที่ 1 ปลดล็อก
    $c->set('childBuy.1', true);
    expect(paxBuyBoxes($c->html()))->toBe([['lap', false, 'buy-0-own'], ['bought', false, 'buy-1-own']]);
});

it('(ข) เพิ่มผู้ใหญ่เป็น 2 ช่องที่ล็อกปลดล็อกเอง', function () {
    $c = paxHome(1, [3, 1]);
    expect(paxBuyBoxes($c->html())[0][0])->toBe('auto');
    $c->call('addAdult');
    expect(paxBuyBoxes($c->html()))->toBe([['lap', false, 'buy-0-own'], ['lap', false, 'buy-1-own']]);
});

it('(ค) ผู้ใหญ่ 1 เด็กเล็ก 3 คน (3, 1, 4): ล็อก 2 คนที่โตกว่า คนเล็กสุดนั่งตัก', function () {
    expect(array_column(paxBuyBoxes(paxHome(1, [3, 1, 4])->html()), 0))->toBe(['auto', 'lap', 'auto']);
});
