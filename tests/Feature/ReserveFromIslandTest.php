<?php

use App\Livewire\Home;
use App\Livewire\Reserve\Wizard;
use App\Models\Booking;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Services\DemoCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

// เที่ยวแรกออกจากเกาะบน /reserve (ข้อมูลเดโม: ท่าเรือแหลมศอก ↔ เกาะกูด/หมาก) และทางเข้าจาก /book กับหน้าแรก

beforeEach(function () {
    Storage::fake('public');
    Mail::fake();
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
    app(DemoCatalog::class)->install(Carbon::create(2026, 12, 8), 10);
});

function fiPort(string $name): int
{
    return Port::where('name', $name)->value('id');
}

function fiIsland(string $slug): int
{
    return Island::where('slug', $slug)->value('id');
}

function fiTrip(string $from, string $to, string $date, string $time): Trip
{
    $route = Route::where('origin_port_id', fiPort($from))->where('destination_port_id', fiPort($to))->firstOrFail();

    return Trip::where('route_id', $route->id)->where('departs_at', "$date $time:00")->firstOrFail();
}

/** ค่าที่ส่งมากับ URL: เกาะกูด → แหลมศอก (สตริงเหมือนคำขอจริง) */
function fiQuery(array $override = []): array
{
    return array_map('strval', array_merge([
        'origin' => fiPort('ท่าเรือเกาะกูด'), 'dest' => fiPort(DemoCatalog::MAINLAND_PORT),
        'type' => 'oneway', 'date' => '2026-12-10', 'pax' => 2,
    ], $override));
}

function fiToSummary($wizard)
{
    return $wizard
        ->set('contactName', 'ลูกค้าออกจากเกาะ')->set('contactPhone', '081-234-5678')->set('emergencyPhone', '089-765-4321')->call('next')
        ->set('contactEmail', 'island@example.test')->set('arrivalBy', 'car')->call('next')
        ->call('next')->call('next')->call('next')->call('next')
        ->assertHasNoErrors()->assertSet('step', 5);
}

it('เปิดจากค่าค้นหาต้นทางเกาะ: ได้ทิศออกจากเกาะ พร้อมเกาะ ท่า วัน และจำนวนคน', function () {
    $kood = fiIsland('koh-kood');
    $sok = fiPort(DemoCatalog::MAINLAND_PORT);

    Livewire::withQueryParams(fiQuery())->test(Wizard::class)
        ->assertSet('direction', 'from_island')->assertSet('tripType', 'oneway')
        ->assertSet('outIslandId', $kood)->assertSet('outPortId', $sok)
        ->assertSet('retIslandId', $kood)->assertSet('retPortId', $sok)
        ->assertSet('outDate', '2026-12-10')->assertSet('totalPax', 2)
        ->assertSee('ออกจากเกาะ')->assertSee('เกาะต้นทาง');
});

it('เที่ยวเดียวออกจากเกาะ: ถึงหน้าตรวจสอบและกดชำระเงินได้การจองของรอบที่ถูกขา', function () {
    $trip = fiTrip('ท่าเรือเกาะกูด', DemoCatalog::MAINLAND_PORT, '2026-12-10', '09:30');
    $c = Livewire::withQueryParams(fiQuery())->test(Wizard::class)
        ->call('next')->assertHasNoErrors()->assertSet('step', 2)
        ->call('pickOutbound', $trip->id)->call('next')->assertSet('step', 4);

    fiToSummary($c)->call('pay')->assertRedirect();

    $b = Booking::latest('id')->with('legs')->firstOrFail();
    expect($b->trip_type)->toBe('oneway')->and($b->legs->pluck('trip_id')->all())->toBe([$trip->id])
        ->and($b->total_amount)->toBe(1200)->and($trip->fresh()->seats_taken)->toBe(2);
});

it('ไป-กลับออกจากเกาะ: ขาไปเกาะ→ฝั่ง ขากลับฝั่ง→เกาะ จนถึงการจอง', function () {
    $out = fiTrip('ท่าเรือเกาะกูด', DemoCatalog::MAINLAND_PORT, '2026-12-10', '09:30');
    $ret = fiTrip(DemoCatalog::MAINLAND_PORT, 'ท่าเรือเกาะกูด', '2026-12-12', '08:30');
    $c = Livewire::withQueryParams(fiQuery(['type' => 'round', 'ret' => '2026-12-12']))->test(Wizard::class)
        ->call('next')->call('pickOutbound', $out->id)->call('next')->assertSet('step', 3)
        ->call('pickReturn', $ret->id)->call('next')->assertHasNoErrors()->assertSet('step', 4);

    fiToSummary($c)->call('pay')->assertRedirect();

    $b = Booking::latest('id')->with('legs.trip.route')->firstOrFail();
    expect($b->trip_type)->toBe('round')
        ->and($b->legs->firstWhere('direction', 'outbound')->trip->route->origin_port_id)->toBe(fiPort('ท่าเรือเกาะกูด'))
        ->and($b->legs->firstWhere('direction', 'return')->trip->route->destination_port_id)->toBe(fiPort('ท่าเรือเกาะกูด'))
        ->and($b->total_amount)->toBe(2400)
        ->and($out->fresh()->seats_taken)->toBe(2)->and($ret->fresh()->seats_taken)->toBe(2);
});

it('ขากลับที่ออกก่อนขาไปถึงฝั่ง เลือกไม่ได้ และข้อความบอกว่าถึงฝั่ง', function () {
    $out = fiTrip('ท่าเรือเกาะกูด', DemoCatalog::MAINLAND_PORT, '2026-12-10', '12:30');
    $early = fiTrip(DemoCatalog::MAINLAND_PORT, 'ท่าเรือเกาะกูด', '2026-12-10', '08:30');

    Livewire::withQueryParams(fiQuery(['type' => 'round', 'ret' => '2026-12-10']))->test(Wizard::class)
        ->call('next')->call('pickOutbound', $out->id)->call('next')
        ->call('pickReturn', $early->id)->assertSet('retTripId', null)
        ->assertHasErrors('retTripId')->assertSee('ถึงฝั่ง')->assertDontSee('ถึงเกาะ');
});

it('เปลี่ยนทิศทาง: ล้างรอบที่เลือก และตัวเลือกยังเป็นเส้นทางจริง', function () {
    $trip = fiTrip(DemoCatalog::MAINLAND_PORT, 'ท่าเรือเกาะกูด', '2026-12-10', '08:30');

    Livewire::test(Wizard::class)->assertSet('direction', 'to_island')
        ->set('tripType', 'oneway')->call('next')->set('outDate', '2026-12-10')->call('pickOutbound', $trip->id)
        ->call('back')->set('direction', 'from_island')
        ->assertSet('outTripId', null)->call('next')->assertHasNoErrors()->assertSet('step', 2)
        ->assertSee('09:30');
});

it('ทิศทางที่ส่งค่าแปลกมา ถูกปรับกลับเป็นไปเกาะ', function () {
    Livewire::test(Wizard::class)->set('direction', 'sideways')->assertSet('direction', 'to_island');
});

it('หน้าแรกกด ⇄ แล้วค้นหา เข้า /reserve ทิศออกจากเกาะ', function () {
    $to = Livewire::test(Home::class)->call('swap')->set('departDate', '2026-12-10')->call('search')->effects['redirect'];

    expect($to)->toStartWith(route('reserve').'?');
    $this->get($to)->assertOk();

    parse_str(parse_url($to, PHP_URL_QUERY), $query);
    Livewire::withQueryParams($query)->test(Wizard::class)
        ->assertSet('direction', 'from_island')->assertSet('outDate', '2026-12-10');
});

it('/book ส่งต่อเข้า /reserve โดยแปลงประเภทการเดินทางตามที่หน้าเดิมเข้าใจ', function (array $in, array $out) {
    $base = ['origin' => (string) fiPort('ท่าเรือเกาะกูด'), 'dest' => (string) fiPort(DemoCatalog::MAINLAND_PORT), 'date' => '2026-12-10', 'pax' => '2'];

    $this->get(route('book', $base + $in))->assertRedirect(route('reserve', array_merge($base + $in, $out)));
})->with([
    'ไม่มี type = เที่ยวเดียว' => [[], ['type' => 'oneway']],
    'round ไม่มีวันกลับ = เที่ยวเดียว' => [['type' => 'round'], ['type' => 'oneway']],
    'round มีวันกลับ' => [['type' => 'round', 'ret' => '2026-12-12'], ['type' => 'round']],
    'type แปลก' => [['type' => 'jet'], ['type' => 'oneway']],
]);
