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
        expect($m[1])->toBe(array_fill(0, $n, 'lap')); // C5: ผู้ใหญ่ 2 + เด็กเล็ก 3 คนก็ฟรีทุกคน ไม่มี auto
    }
    $c = Livewire::test(Home::class)->call('addChild')->set('childAges.0', '9');
    expect($c->html())->not->toContain('data-buy-seat');
});

/** ช่องติ๊กรายคน: [status, ติ๊ก (attribute checked), disabled, ผูก wire:model childBuy.i] เรียงตามเด็ก */
function paxBuyBoxes(string $html): array
{
    preg_match_all('/<label[^>]*data-buy-seat="(\w+)"[^>]*>(.*?)<\/label>/s', $html, $m, PREG_SET_ORDER);

    return array_map(fn ($x) => [
        $x[1],
        (bool) preg_match('/<input[^>]*\schecked[\s>]/', $x[2]),
        (bool) preg_match('/<input[^>]*\sdisabled[\s>]/', $x[2]),
        (bool) preg_match('/wire:model\.live="childBuy\.\d+"/', $x[2]),
    ], $m);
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

it('C5: ผู้ใหญ่ 1 + เด็กเล็ก 3 ปี กับ 1 ปี ทั้งสองช่องเป็นช่องธรรมดา ไม่ติ๊กอัตโนมัติ ไม่มีข้อความล็อก', function () {
    $c = paxHome(1, [3, 1]);
    expect(paxBuyBoxes($c->html()))->toBe([['lap', false, false, true], ['lap', false, false, true]])
        ->and($c->html())->not->toContain('data-buy-locked')->not->toContain('data-care-hint')->not->toContain('ผู้ใหญ่ 1 คนดูแลเด็กเล็กได้ 1 คน')
        ->and($c->get('childBuy'))->toBe([]);

    // ติ๊กคนที่ 2: เฉพาะคนนั้นเป็น bought คนที่ 1 ยังนั่งตัก
    $c->set('childBuy.1', true);
    expect(array_column(paxBuyBoxes($c->html()), 0))->toBe(['lap', 'bought']);
    // ติ๊กทั้งคู่
    $c->set('childBuy.0', true);
    expect(array_column(paxBuyBoxes($c->html()), 0))->toBe(['bought', 'bought']);
});

it('C5: ผู้ใหญ่ 1 + เด็กเล็ก 3 คน (3, 1, 4) ไม่ติ๊กเลย ฟรีทุกคน และเพิ่มผู้ใหญ่ไม่เปลี่ยนอะไร', function () {
    $c = paxHome(1, [3, 1, 4]);
    expect(array_column(paxBuyBoxes($c->html()), 0))->toBe(['lap', 'lap', 'lap']);
    $c->call('addAdult');
    expect(array_column(paxBuyBoxes($c->html()), 0))->toBe(['lap', 'lap', 'lap']);
});

it('H5: ส่วนหัวหน้าแรกไม่มีปุ่ม "จองตั๋ว" ทางเข้าในหน้าคือกล่องค้นหา (form search) ทางเดียว', function () {
    $html = Livewire::test(Home::class)->html();
    $hero = substr($html, 0, strpos($html, 'wire:submit="search"'));
    expect($hero)->not->toContain('จองตั๋ว')->not->toContain(route('reserve'))
        ->and($html)->toContain('wire:submit="search"');
});

it('H5: กล่องผู้โดยสารมีปุ่ม "ยืนยัน" หลักท้ายกล่อง (ปิดอย่างเดียว ไม่ผูก wire) และไม่มีปุ่ม "ปิด" เดิม', function () {
    $html = Livewire::test(Home::class)->html();
    $box = substr($html, strpos($html, 'data-passengers'));
    $box = substr($box, 0, strpos($box, 'ค้นหาเที่ยวเรือ'));
    expect($box)->toMatch('/<button type="button" data-sheet-confirm @click="open = false[^"]*"\s+class="btn-primary mt-3 w-full[^"]*">ยืนยัน<\/button>/')
        ->and(substr_count($box, 'data-sheet-confirm'))->toBe(1)
        ->and($box)->not->toMatch('/md:hidden">ปิด<\/button>/');
    // ปฏิทินวันที่ยังใช้ปุ่ม "ปิด" เฉพาะมือถือเหมือนเดิม
    expect(substr($html, strpos($html, 'data-date-picker="departDate"'), 12000))->toContain('md:hidden">ปิด</button>');
});
