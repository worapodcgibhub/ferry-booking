<?php

use App\Livewire\BookingStatus;
use App\Livewire\Home;
use App\Livewire\Reserve\Wizard;
use App\Models\Island;
use App\Models\Port;
use App\Models\Trip;
use App\Services\BookingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

// ทางไปหน้าจองใหม่ /reserve: ปุ่ม "จองตั๋ว", redirect จาก /book และค่าตั้งต้นจากฟอร์มค้นหาหน้าแรก

beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

function bnPort(string $name): int
{
    return Port::where('name', $name)->value('id');
}

/** ค่าที่ฟอร์มค้นหาหน้าแรกส่ง: แหลมงอบ → เกาะหมาก (ไม่ใช่ค่าตั้งต้นของ wizard) */
function bnQuery(array $override = []): array
{
    // ค่าจาก URL เป็นสตริงเสมอเหมือนคำขอจริง
    return array_map('strval', array_merge([
        'origin' => bnPort('ท่าเรือแหลมงอบ'), 'dest' => bnPort('ท่าเรือเกาะหมาก'), 'type' => 'round',
        'date' => '2026-12-10', 'ret' => '2026-12-12', 'pax' => 3,
    ], $override));
}

function bnWizard(array $query)
{
    return Livewire::withQueryParams($query)->test(Wizard::class);
}

function bnDefaults($wizard)
{
    return $wizard->assertSet('step', 1)->assertSet('tripType', 'round')
        ->assertSet('outPortId', bnPort('ท่าเรือตราด'))
        ->assertSet('outIslandId', Island::where('slug', 'koh-kood')->value('id'))
        ->assertSet('outDate', '2026-12-05')->assertSet('retDate', '2026-12-05')
        ->assertSet('adults', 1)->assertSet('totalPax', 1);
}

// ---------- ปุ่มและลิงก์ ----------

it('หน้าแรกมีลิงก์ "จองตั๋ว" ไป /reserve เฉพาะเมนูจอใหญ่และเมนูมือถือ (H5: ไม่มีปุ่มในส่วนหัวหน้าแรก ทางเข้าในหน้าคือกล่องค้นหา)', function () {
    $html = $this->get('/')->assertOk()->getContent();

    preg_match_all('#<a [^>]*href="'.preg_quote(route('reserve'), '#').'"[^>]*>(.*?)</a>#su', $html, $m);
    // R4: เมนูจอใหญ่และมือถือเป็น nav เดียวกัน (site-nav) จึงมีลิงก์ "จองตั๋ว" ตัวเดียว และอยู่ในเมนูของ header (ไม่ใช่ปุ่ม)
    expect(count(array_filter($m[1], fn ($text) => str_contains($text, 'จองตั๋ว'))))->toBe(1);
    $nav = substr($html, strpos($html, '<nav id="site-nav"'), strpos($html, '</nav>', strpos($html, '<nav id="site-nav"')) - strpos($html, '<nav id="site-nav"'));
    expect($nav)->toMatch('#<a href="'.preg_quote(route('reserve'), '#').'"[^>]*>จองตั๋ว</a>#u');
});

it('หน้าสถานะที่จองไม่สำเร็จแล้ว: ปุ่ม "จองใหม่" ไป /reserve', function () {
    Mail::fake();
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();
    $b = app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 1, 'contact_name' => 'ก', 'contact_phone' => '0812345678',
        'contact_email' => 'bn@example.test', 'idempotency_key' => 'bn-expired-1',
    ]);
    $this->travel(61)->minutes();

    $html = Livewire::test(BookingStatus::class, ['token' => $b->access_token])->assertSee('จองใหม่')->html();

    expect($html)->toMatch('#<a [^>]*href="'.preg_quote(route('reserve'), '#').'"[^>]*>(?:(?!</a>).)*จองใหม่#su');
});

// ---------- /book ----------

it('/book ที่ไม่มีค่าค้นหา redirect ไป /reserve', function (string $url) {
    $this->get($url)->assertRedirect(route('reserve'));
})->with(['/book']);

it('/book พร้อมค่าค้นหาของเส้นทางฝั่ง → เกาะ redirect ไป /reserve พร้อมค่าเดิม', function () {
    $this->get(route('book', bnQuery()))->assertRedirect(route('reserve', bnQuery()));
});

it('ฟอร์มค้นหาหน้าแรกพาลูกค้าไปถึง /reserve พร้อมค่าที่เลือก', function () {
    $to = Livewire::test(Home::class)->call('selectIsland', 'koh-mak')
        ->set('departDate', '2026-12-10')->set('adults', 3)->call('search')->effects['redirect'];

    $this->get($to)->assertOk();

    expect($to)->toStartWith(route('reserve').'?')->toContain('date=2026-12-10')->toContain('adults=3');
});

it('/book เส้นทางออกจากเกาะก็ส่งต่อไป /reserve เหมือนกัน', function (string $type) {
    $query = bnQuery(['origin' => bnPort('ท่าเรือเกาะหมาก'), 'dest' => bnPort('ท่าเรือแหลมงอบ'), 'type' => $type]);

    $this->get(route('book', $query))->assertRedirect(route('reserve', $query));
})->with(['oneway', 'round']);

it('/book ที่ค่าเส้นทางใช้ไม่ได้ redirect ไป /reserve', function () {
    $this->get('/book?origin=999999&dest=abc')->assertRedirect();
});

// ---------- /reserve รับค่าตั้งต้น ----------

it('/reserve เติมเส้นทาง ประเภท วันที่ และจำนวนคนจาก URL', function () {
    $mak = Island::where('slug', 'koh-mak')->value('id');

    bnWizard(bnQuery())->assertSet('step', 1)->assertSet('tripType', 'round')
        ->assertSet('outPortId', bnPort('ท่าเรือแหลมงอบ'))->assertSet('outIslandId', $mak)
        ->assertSet('retIslandId', $mak)->assertSet('retPortId', bnPort('ท่าเรือแหลมงอบ'))
        ->assertSet('outDate', '2026-12-10')->assertSet('retDate', '2026-12-12')
        ->assertSet('adults', 3)->assertSet('children', 0)->assertSet('totalPax', 3)->assertHasNoErrors();
});

it('เที่ยวเดียว: ไม่ต้องมีวันกลับ', function () {
    bnWizard(['type' => 'oneway', 'date' => '2026-12-10'])
        ->assertSet('tripType', 'oneway')->assertSet('outDate', '2026-12-10')->assertSet('retDate', '2026-12-10');
});

it('เปิดผ่าน HTTP จริงพร้อมค่าใน URL ได้', function () {
    $this->get(route('reserve', bnQuery()))->assertOk()->assertSee('เลือกรอบเรือ');
});

it('ค่าที่ผิดใน URL ถูกเมิน ใช้ค่าตั้งต้นเดิม', function (array $query) {
    bnDefaults(bnWizard($query))->assertHasNoErrors();
})->with([
    'ไม่มีอะไรเลย' => [[]],
    'ค่าขยะ' => [['origin' => 'x', 'dest' => '999999', 'type' => 'jet', 'date' => '2026-13-45', 'ret' => 'พรุ่งนี้', 'pax' => 'abc']],
    'เป็น array' => [['origin' => [1], 'dest' => [2], 'type' => ['oneway'], 'date' => ['2026-12-10'], 'ret' => ['2026-12-12'], 'pax' => [3]]],
    'วันในอดีต' => [['date' => '2026-12-01', 'ret' => '2026-12-02']],
    'วันไกลเกิน' => [['date' => '2027-12-01', 'ret' => '2027-12-02']],
    'คนเกินหรือเป็นศูนย์' => [['pax' => 0]],
    'คนมากเกินสูงสุด' => [['pax' => 999]],
]);

it('วันกลับก่อนวันไปถูกเมิน ใช้วันกลับเท่าวันไป', function () {
    bnWizard(['date' => '2026-12-10', 'ret' => '2026-12-08'])->assertSet('outDate', '2026-12-10')->assertSet('retDate', '2026-12-10');
});
