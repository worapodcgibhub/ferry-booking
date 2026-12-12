<?php

use App\Livewire\Home;
use App\Livewire\Reserve\Wizard;
use App\Models\Island;
use App\Models\Port;
use App\Services\WizardOptions;
use App\Support\ReserveSearch;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

// ค่าค้นหาจากหน้าแรกไป /reserve: ตรวจเข้มงวด (ไม่ครบ = กลับหน้าแรก) และผู้โดยสาร ผู้ใหญ่/เด็ก/อายุ ส่งต่อทาง query string

beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

function rsQuery(array $override = []): array
{
    return array_map('strval', array_merge([
        'origin' => Port::where('name', 'ท่าเรือตราด')->value('id'), 'dest' => Port::where('name', 'ท่าเรือเกาะกูด')->value('id'),
        'type' => 'round', 'date' => '2026-12-10', 'ret' => '2026-12-12', 'adults' => 2, 'children' => 2, 'ages' => '3,8',
    ], $override));
}

function rsParse(array $query): ?ReserveSearch
{
    return ReserveSearch::fromQuery($query, app(WizardOptions::class));
}

it('อ่านค่าครบ: เส้นทาง ทิศ วัน ผู้ใหญ่ เด็ก และอายุเด็กรายคน', function () {
    $s = rsParse(rsQuery());

    expect($s->direction)->toBe('to_island')->and($s->tripType)->toBe('round')
        ->and($s->date)->toBe('2026-12-10')->and($s->ret)->toBe('2026-12-12')
        ->and($s->adults)->toBe(2)->and($s->childAges)->toBe([3, 8])
        ->and($s->route->destination->name)->toBe('ท่าเรือเกาะกูด');
});

it('เที่ยวเดียวไม่มีวันกลับ และไม่มีเด็กก็ไม่ต้องมี ages', function () {
    $s = rsParse(rsQuery(['type' => 'oneway', 'ret' => '', 'children' => 0, 'ages' => '']));

    expect($s->ret)->toBeNull()->and($s->childAges)->toBe([])->and($s->adults)->toBe(2);
});

it('ต้นทางเป็นเกาะ: ทิศออกจากเกาะ', function () {
    $s = rsParse(rsQuery(['origin' => Port::where('name', 'ท่าเรือเกาะกูด')->value('id'), 'dest' => Port::where('name', 'ท่าเรือตราด')->value('id')]));

    expect($s->direction)->toBe('from_island');
});

it('pax=N แบบเก่าอ่านเป็นผู้ใหญ่ N คน', function () {
    $s = rsParse(rsQuery(['adults' => '', 'children' => 0, 'ages' => '', 'pax' => 3, 'type' => 'oneway']));

    expect($s->adults)->toBe(3)->and($s->childAges)->toBe([]);
});

it('ค่าที่ใช้ไม่ได้ → null', function (array $override) {
    expect(rsParse(rsQuery($override)))->toBeNull();
})->with([
    'ไม่มีเส้นทาง' => [['origin' => 999999]],
    'ท่าสลับกันผิด (ฝั่ง→ฝั่ง)' => [['dest' => '']],
    'ไม่มีวัน' => [['date' => '']],
    'วันผ่านไปแล้ว' => [['date' => '2026-12-01', 'ret' => '2026-12-12']],
    'วันไกลเกินกำหนดจอง' => [['date' => '2027-12-01', 'ret' => '2027-12-02']],
    'วันกลับก่อนวันไป' => [['ret' => '2026-12-08']],
    'ไป-กลับไม่มีวันกลับ' => [['ret' => '']],
    'ไม่มีประเภทการเดินทาง' => [['type' => '']],
    'ผู้ใหญ่ 0' => [['adults' => 0]],
    'ไม่มีผู้ใหญ่/pax' => [['adults' => '']],
    'รวมเกินสูงสุด' => [['adults' => 9, 'children' => 2, 'ages' => '3,8']],
    'จำนวนอายุไม่ตรงจำนวนเด็ก' => [['ages' => '3']],
    'อายุเกินเด็ก (12)' => [['ages' => '3,12']],
    'อายุไม่ใช่ตัวเลข' => [['ages' => '3,x']],
]);

it('/reserve ที่ค่าไม่ครบ ส่งกลับหน้าแรก (คงเกาะที่ระบุ) ค่าครบเปิดได้', function () {
    $this->get('/reserve')->assertRedirect(route('home'));
    $this->get('/reserve?island=koh-mak')->assertRedirect(route('home', ['island' => 'koh-mak']));
    $this->get(route('reserve', rsQuery(['ages' => '3'])))->assertRedirect(route('home'));
    $this->get(route('reserve', rsQuery()))->assertOk();
});

it('wizard อ่านผู้ใหญ่ เด็ก และอายุเด็กจาก URL', function () {
    Livewire::withQueryParams(rsQuery())->test(Wizard::class)
        ->assertSet('adults', 2)->assertSet('children', 2)->assertSet('childAges', [3, 8])->assertSet('totalPax', 4);
});

it('หน้าแรก: ปุ่ม +/− ผู้ใหญ่และเด็ก จำกัดผู้ใหญ่อย่างน้อย 1 และรวมไม่เกินสูงสุด', function () {
    $c = Livewire::test(Home::class)->assertSet('adults', 2)->assertSet('children', 0)
        ->call('removeAdult')->call('removeAdult')->assertSet('adults', 1)
        ->call('addChild')->call('addChild')->assertSet('children', 2)->assertSet('childAges', ['', ''])
        ->call('removeChild')->assertSet('childAges', ['']);

    for ($i = 0; $i < 20; $i++) {
        $c->call('addAdult')->call('addChild');
    }
    $c->assertSet('adults', 5)->assertSet('children', 5)->assertSet('childAges', ['', '', '', '', '']);
    expect(config('ferry.max_passengers'))->toBe(10);
});

it('หน้าแรก: ค้นหาโดยเด็กยังไม่เลือกอายุไม่ได้ เลือกครบแล้วส่งผู้ใหญ่ เด็ก อายุ เข้า /reserve', function () {
    $c = Livewire::test(Home::class)->set('departDate', '2026-12-10')->set('tripType', 'oneway')
        ->call('addChild')->call('addChild')
        ->call('search')->assertHasErrors(['childAges.0', 'childAges.1'])->assertNoRedirect();

    $to = $c->set('childAges.0', '3')->set('childAges.1', '8')->call('search')->assertHasNoErrors()->effects['redirect'];

    expect($to)->toStartWith(route('reserve').'?')->toContain('adults=2')->toContain('children=2')->toContain('ages=3%2C8');
    $this->get($to)->assertOk(); // ค่าที่หน้าแรกส่ง ผ่านการตรวจของ /reserve
});

it('หน้าแรก: อายุเด็กเกินเกณฑ์ค้นหาไม่ได้', function () {
    Livewire::test(Home::class)->call('addChild')->set('childAges.0', '12')->call('search')->assertHasErrors(['childAges.0']);
});

it('หน้าแรก: กลับมาจากปุ่มแก้ไขแล้วค่าที่เคยเลือกอยู่ครบ', function () {
    $mak = Island::where('slug', 'koh-mak')->first();
    $q = rsQuery([
        'origin' => Port::where('name', 'ท่าเรือแหลมงอบ')->value('id'), 'dest' => Port::where('name', 'ท่าเรือเกาะหมาก')->value('id'),
        'type' => 'oneway', 'ret' => '', 'ages' => '5,0',
    ]);

    Livewire::withQueryParams($q)->test(Home::class)
        ->assertSet('islandSlug', $mak->slug)->assertSet('originId', (int) $q['origin'])->assertSet('destinationId', (int) $q['dest'])
        ->assertSet('tripType', 'oneway')->assertSet('departDate', '2026-12-10')
        ->assertSet('adults', 2)->assertSet('children', 2)->assertSet('childAges', ['5', '0']);
});
