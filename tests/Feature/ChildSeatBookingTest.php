<?php

use App\Livewire\Reserve\Wizard;
use App\Models\Booking;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Services\BookingService;
use App\Services\WizardOptions;
use App\Support\FerrySettings;
use App\Support\ReserveSearch;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * ระยะ C2: กฎเด็กเล็ก (PassengerPlan) ต่อเข้าการจองจริงและ Wizard
 * ค่าเริ่มต้น อายุเริ่มเก็บเงิน 5: 0–4 นั่งตัก ฟรี ไม่ใช้ที่นั่ง (C5: ไม่จำกัดจำนวนต่อผู้ใหญ่ ไม่มีการซื้อที่นั่งอัตโนมัติ)
 * ราคาในเทสต์: ผู้ใหญ่ 600 เด็ก 400 ความจุ 10
 */
function c2Trip(): Trip
{
    $island = Island::create(['name' => 'เกาะ C2', 'slug' => 'c2-test']);
    $a = Port::create(['name' => 'ท่า C2 A']);
    $b = Port::create(['name' => 'ท่า C2 B', 'island_id' => $island->id]);
    $route = Route::create(['origin_port_id' => $a->id, 'destination_port_id' => $b->id, 'island_id' => $island->id, 'duration_minutes' => 60, 'child_price' => 400]);
    $day = now()->addDays(3)->startOfDay();

    return Trip::create(['route_id' => $route->id, 'departs_at' => $day->copy()->setTime(8, 0), 'arrives_at' => $day->copy()->setTime(9, 0), 'price' => 600, 'capacity' => 10]);
}

function c2Book(Trip $trip, int $pax, array $ages, mixed $buy = []): Booking
{
    return app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => $pax, 'child_ages' => $ages, 'child_buy' => $buy,
        'contact_name' => 'ผู้จอง C2', 'contact_phone' => '0810000000', 'contact_email' => 'c2@example.test',
        'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

// ---------- BookingService ----------

it('เด็กเล็กนั่งตักไม่หักที่นั่ง: ผู้ใหญ่ 2 + เด็ก 1 ขวบ และ 4 ขวบ หัก 2 ที่ ฟรี', function () {
    $trip = c2Trip();
    $b = c2Book($trip, 4, [1, 4]);
    $leg = $b->legs->first();

    expect($trip->fresh()->seats_taken)->toBe(2)
        ->and($b->total_amount)->toBe(1200)
        ->and([$leg->passengers, $leg->headcount, $leg->children_free, $leg->children_paid])->toBe([2, 4, 2, 0])
        ->and($b->child_seats)->toBe(['lap', 'lap'])
        ->and($b->child_charge_start_age)->toBe(5)
        ->and($b->passengers)->toBe(4);
});

it('ติ๊กซื้อที่นั่งให้เด็กเล็ก: คิดราคาเด็กและหักที่นั่ง', function () {
    $trip = c2Trip();
    $b = c2Book($trip, 2, [3], [0]);
    $leg = $b->legs->first();

    expect($trip->fresh()->seats_taken)->toBe(2)
        ->and($b->total_amount)->toBe(600 + 400)
        ->and([$leg->passengers, $leg->headcount, $leg->children_paid, $leg->children_free])->toBe([2, 2, 1, 0])
        ->and($b->child_seats)->toBe(['bought']);
});

it('C5: เด็กเล็กเกินจำนวนผู้ใหญ่ยังฟรีนั่งกับผู้ปกครอง ไม่หักที่นั่ง ไม่มีการซื้อให้อัตโนมัติ', function () {
    $trip = c2Trip();
    $b = c2Book($trip, 3, [1, 3]);

    expect($b->child_seats)->toBe(['lap', 'lap'])
        ->and($trip->fresh()->seats_taken)->toBe(1)
        ->and($b->total_amount)->toBe(600)
        ->and($b->legs->first()->headcount)->toBe(3);

    // ผู้ใหญ่ 1 เด็กเล็ก 3 คน (4, 0, 2): ฟรีทุกคน
    $b = c2Book($trip, 4, [4, 0, 2]);
    expect($b->child_seats)->toBe(['lap', 'lap', 'lap'])->and($b->total_amount)->toBe(600);
});

it('headcount นับเด็กเล็กทุกคน (นั่งตัก และซื้อเอง)', function () {
    $trip = c2Trip();
    // ผู้ใหญ่ 2 เด็กเล็ก 4 คน (ติ๊กซื้อคนแรก) เด็ก 8 ขวบ 1: bought 1, นั่งตัก 3, child 1 (C5: ไม่มี auto)
    $b = c2Book($trip, 7, [0, 1, 2, 3, 8], [0]);
    $leg = $b->legs->first();

    expect($b->child_seats)->toBe(['bought', 'lap', 'lap', 'lap', 'child'])
        ->and($leg->headcount)->toBe(7)
        ->and($leg->passengers)->toBe(4)
        ->and($trip->fresh()->seats_taken)->toBe(4)
        ->and($b->total_amount)->toBe(2 * 600 + 2 * 400);
});

it('child_buy ที่ผิด (ชี้เด็กที่จ่ายอยู่แล้ว ซ้ำ ไม่ใช่รายการ) ถูกปฏิเสธก่อนกันที่นั่ง', function (mixed $buy) {
    $trip = c2Trip();

    expect(fn () => c2Book($trip, 2, [8], $buy))->toThrow(\App\Exceptions\BookingException::class);
    expect($trip->fresh()->seats_taken)->toBe(0)->and(Booking::count())->toBe(0);
})->with([
    'เด็กจ่ายราคาเด็กอยู่แล้ว' => [[0]],
    'index เกิน' => [[1]],
    'ไม่ใช่รายการ' => ['0'],
    'สตริงในรายการ' => [['0']],
]);

it('เปลี่ยนอายุเริ่มเก็บเงิน: การจองใหม่คิดตามเกณฑ์ใหม่ การจองเก่าไม่เปลี่ยน', function () {
    $trip = c2Trip();
    $old = c2Book($trip, 2, [4]);
    expect($old->total_amount)->toBe(600)->and($trip->fresh()->seats_taken)->toBe(1);

    FerrySettings::setChildChargeStartAge(4);
    $new = c2Book($trip, 2, [4]);

    expect($new->total_amount)->toBe(1000)
        ->and($new->child_seats)->toBe(['child'])
        ->and($new->child_charge_start_age)->toBe(4)
        ->and($new->legs->first()->passengers)->toBe(2)
        ->and($trip->fresh()->seats_taken)->toBe(3);

    $old = $old->fresh('legs');
    expect($old->total_amount)->toBe(600)
        ->and($old->child_seats)->toBe(['lap'])
        ->and($old->child_charge_start_age)->toBe(5)
        ->and([$old->legs->first()->passengers, $old->legs->first()->headcount, $old->legs->first()->amount])->toBe([1, 2, 600]);

    // ยกเลิกการจองเก่า: คืนเฉพาะที่นั่งที่กันไว้ตอนจอง (1)
    app(BookingService::class)->release($old, 'cancelled');
    expect($trip->fresh()->seats_taken)->toBe(2);
});

// ---------- URL (buy) และ Wizard ----------

function c2Route(): Route
{
    return Route::where('origin_port_id', Port::where('name', 'ท่าเรือตราด')->value('id'))
        ->where('destination_port_id', Port::where('name', 'ท่าเรือเกาะกูด')->value('id'))->firstOrFail();
}

function c2OutTrip(): Trip
{
    return Trip::where('route_id', c2Route()->id)->where('departs_at', '2026-12-06 11:00:00')->firstOrFail();
}

function c2Query(array $extra = []): array
{
    $r = c2Route();

    return array_merge(['origin' => (string) $r->origin_port_id, 'dest' => (string) $r->destination_port_id, 'type' => 'oneway',
        'date' => '2026-12-06', 'adults' => '1', 'children' => '2', 'ages' => '1,3'], $extra);
}

/** ถึงหน้าสรุปด้วย query ที่กำหนด */
function c2Summary(array $query)
{
    $c = Livewire::withQueryParams($query)->test(Wizard::class)->set('outDate', '2026-12-06')
        ->call('pickOutbound', c2OutTrip()->id)->call('next')->assertHasNoErrors()->assertSet('step', 2);
    foreach (['contactName' => 'สมชาย ใจดี', 'contactPhone' => '0812345678', 'emergencyPhone' => '0898765432', 'contactEmail' => 'somchai@example.com', 'arrivalBy' => 'car', 'pet' => 'no'] as $f => $v) {
        $c->set($f, $v);
    }

    return $c->call('next')->assertHasNoErrors()->assertSet('step', 3);
}

function c2Call($c, string $method): mixed
{
    return (fn () => $this->{$method}())->call($c->instance());
}


describe('Wizard และ buy ใน URL', function () {
    beforeEach(function () {
        Storage::fake('public');
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
        $this->seed(DatabaseSeeder::class);
    });

    it('ReserveSearch รับ buy เฉพาะเด็กเล็กที่ติ๊กเอง ค่าผิดถูกตัดทิ้ง ไม่ทำให้ค้นหาไม่ผ่าน', function () {
        $s = fn (array $q) => ReserveSearch::fromQuery($q, app(WizardOptions::class));

        expect($s(c2Query())->childBuy)->toBe([])
            ->and($s(c2Query(['buy' => '1']))->childBuy)->toBe([1])
            ->and($s(c2Query(['buy' => '1,0,1,x,9,-1']))->childBuy)->toBe([0, 1])
            // เด็ก 8 ขวบจ่ายราคาเด็กอยู่แล้ว ติ๊กไม่ได้
            ->and($s(c2Query(['ages' => '8,3', 'buy' => '0']))->childBuy)->toBe([]);
    });

    it('buy ใน URL ที่ว่างหรือขยะถูกตัดทิ้ง: เด็กเล็กทุกคนนั่งตักฟรี (C5 ไม่มีการติ๊กอัตโนมัติ)', function () {
        $trip = c2OutTrip()->load('route');
        $adult = (int) $trip->price;
        $child = (int) ($trip->route->child_price ?? $adult);

        // ผู้ใหญ่ 1 เด็กเล็ก 2 คน ไม่ส่ง buy / ส่ง buy ขยะ: จ่ายเฉพาะผู้ใหญ่ ใช้ 1 ที่นั่ง
        foreach ([[], ['buy' => ''], ['buy' => 'x,99'], ['buy' => '-0']] as $extra) {
            $c = c2Summary(c2Query($extra));
            expect($c->get('shownTotal'))->toBe($adult)
                ->and(c2Call($c, 'passengerPlan')->childStatuses)->toBe(['lap', 'lap'])
                ->and(c2Call($c, 'seatsNeeded'))->toBe(1);
        }

        // ค่าใน Wizard ล็อกไว้ แก้ผ่านคำขอ Livewire ไม่ได้
        expect(fn () => c2Summary(c2Query())->set('childBuy', []))->toThrow(CannotUpdateLockedPropertyException::class);
        expect(fn () => c2Summary(c2Query())->set('childAges', [12, 12]))->toThrow(CannotUpdateLockedPropertyException::class);
    });

    it('buy ติ๊กเอง: ราคาและที่นั่งตามที่ติ๊ก การจองจริงได้ค่าเดียวกัน', function () {
        $trip = c2OutTrip()->load('route');
        $adult = (int) $trip->price;
        $child = (int) ($trip->route->child_price ?? $adult);
        $before = $trip->seats_taken;

        // ติ๊กคนแรก (1 ขวบ): bought + อีกคนนั่งตักได้ ไม่มี auto
        $c = c2Summary(c2Query(['buy' => '0']));
        expect($c->get('childBuy'))->toBe([0])
            ->and(c2Call($c, 'passengerPlan')->childStatuses)->toBe(['bought', 'lap'])
            ->and($c->get('shownTotal'))->toBe($adult + $child);

        $c->call('pay');
        $b = Booking::latest('id')->first();
        expect($b->child_seats)->toBe(['bought', 'lap'])
            ->and($b->total_amount)->toBe($adult + $child)
            ->and($b->legs->first()->headcount)->toBe(3)
            ->and($trip->fresh()->seats_taken)->toBe($before + 2);
    });

    it('fingerprint ใส่ธงซื้อที่นั่งรายคน: ซื้อต่างกัน idempotency key ต่างกัน', function () {
        // ผู้ใหญ่ 2 เด็กเล็ก 2 คน: ไม่ติ๊ก (lap, lap) / ติ๊กคนที่ 2 (lap, bought) / ติ๊กคนแรก (bought, lap)
        $base = ['adults' => '2', 'children' => '2', 'ages' => '1,3'];
        $none = c2Summary(c2Query($base));
        $second = c2Summary(c2Query($base + ['buy' => '1']));
        $first = c2Summary(c2Query($base + ['buy' => '0']));
        // ผู้ใหญ่ 1 ไม่ติ๊ก (lap, lap; C5 ไม่มี auto) ต่างจากผู้ใหญ่ 1 ที่ติ๊กคนแรกเอง (bought, lap)
        $auto = c2Summary(c2Query());
        $own = c2Summary(c2Query(['buy' => '0']));

        $fps = array_map(fn ($c) => c2Call($c, 'fingerprint'), [$none, $second, $first, $auto, $own]);
        $keys = array_map(fn ($c) => c2Call($c, 'idempotencyKey'), [$none, $second, $first, $auto, $own]);
        expect(array_unique($fps))->toHaveCount(5)->and(array_unique($keys))->toHaveCount(5);

        // ข้อมูลเดียวกัน fingerprint เดียวกัน
        expect(c2Call(c2Summary(c2Query($base + ['buy' => '1'])), 'fingerprint'))->toBe($fps[1]);
    });

    it('ปุ่มรอบขั้น 1 ใช้จำนวนที่นั่งจาก plan: เด็กเล็กนั่งตักไม่นับ', function () {
        $trip = c2OutTrip();
        // ผู้ใหญ่ 2 เด็กเล็ก 2 คน (4 คน ใช้ 2 ที่นั่ง) เหลือ 2 ที่: เลือกได้
        $trip->update(['seats_taken' => $trip->capacity - 2]);
        $q = c2Query(['adults' => '2']);
        Livewire::withQueryParams($q)->test(Wizard::class)->set('outDate', '2026-12-06')
            ->assertSee('ว่าง 2 ที่')->call('pickOutbound', $trip->id)->assertHasNoErrors()->assertSet('outTripId', $trip->id);

        // ติ๊กซื้อที่นั่ง 1 คน: ใช้ 3 ที่นั่ง เหลือ 2 ไม่พอ
        Livewire::withQueryParams($q + ['buy' => '0'])->test(Wizard::class)->set('outDate', '2026-12-06')
            ->assertSee('ที่นั่งไม่พอ (เหลือ 2)')->call('pickOutbound', $trip->id)->assertHasErrors('outTripId');
    });
});

// ---------- C5: ตัดกติกาผู้ใหญ่ 1 คนดูแลเด็กเล็กได้ 1 คน ----------

it('C5: ผู้ใหญ่ 1 + เด็กเล็ก 3 คน ไม่ติ๊ก / ติ๊ก 1 คน / ติ๊กทุกคน: ที่นั่งที่หักและยอดตามที่ติ๊กเท่านั้น', function () {
    $trip = c2Trip();

    $none = c2Book($trip, 4, [1, 3, 4]);
    expect($trip->fresh()->seats_taken)->toBe(1)
        ->and($none->total_amount)->toBe(600)
        ->and($none->child_seats)->toBe(['lap', 'lap', 'lap'])
        ->and([$none->legs->first()->passengers, $none->legs->first()->headcount, $none->legs->first()->children_paid, $none->legs->first()->children_free])->toBe([1, 4, 0, 3]);

    $one = c2Book($trip, 4, [1, 3, 4], [1]);
    expect($trip->fresh()->seats_taken)->toBe(1 + 2)
        ->and($one->total_amount)->toBe(600 + 400)
        ->and($one->child_seats)->toBe(['lap', 'bought', 'lap'])
        ->and([$one->legs->first()->passengers, $one->legs->first()->headcount])->toBe([2, 4]);

    $all = c2Book($trip, 4, [1, 3, 4], [0, 1, 2]);
    expect($trip->fresh()->seats_taken)->toBe(1 + 2 + 4)
        ->and($all->total_amount)->toBe(600 + 3 * 400)
        ->and($all->child_seats)->toBe(['bought', 'bought', 'bought'])
        ->and([$all->legs->first()->passengers, $all->legs->first()->headcount])->toBe([4, 4]);
});

it('C5: child_buy ผิด (ชี้เด็กที่ไม่ใช่เด็กเล็ก ผู้ใหญ่ index เกิน ซ้ำ) ยังถูกปฏิเสธก่อนกันที่นั่ง', function (array $ages, mixed $buy) {
    $trip = c2Trip();

    expect(fn () => c2Book($trip, 1 + count($ages), $ages, $buy))->toThrow(\App\Exceptions\BookingException::class);
    expect($trip->fresh()->seats_taken)->toBe(0)->and(Booking::count())->toBe(0);
})->with([
    'เด็ก 8 ขวบ (ราคาเด็กอยู่แล้ว)' => [[1, 8], [1]],
    'อายุ 12 (นับเป็นผู้ใหญ่)' => [[1, 12], [1]],
    'index เกินจำนวนเด็ก' => [[1, 3], [2]],
    'ซ้ำ' => [[1, 3], [0, 0]],
]);

it('C5: การจองเก่าที่ snapshot เป็น auto (ระบบซื้อให้ตามกฎเดิม) แสดงและคืนที่นั่งเหมือนเดิม', function () {
    $trip = c2Trip();
    // จำลองการจองก่อน C5: ผู้ใหญ่ 1 เด็กเล็ก 1,3 → ['lap', 'auto'] ใช้ 2 ที่นั่ง ยอด 1,000
    $b = c2Book($trip, 3, [1, 3], [1]);
    $b->update(['child_seats' => ['lap', 'auto']]);
    $b = $b->fresh('legs');

    expect($b->childSeatCounts())->toBe(['lap' => 1, 'bought' => 1])
        ->and($b->passengerSummary())->toBe('ผู้โดยสาร 3 คน (ใช้ 2 ที่นั่ง)')
        ->and($b->total_amount)->toBe(1000)
        ->and(collect($b->legs->first()->priceLines())->pluck('label')->all())->toContain('เด็กเล็กซื้อที่นั่ง (ราคาเด็ก)')
        ->and($trip->fresh()->seats_taken)->toBe(2);

    app(BookingService::class)->release($b, 'cancelled');
    expect($trip->fresh()->seats_taken)->toBe(0);
});

describe('C5 Wizard', function () {
    beforeEach(function () {
        Storage::fake('public');
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
        $this->seed(DatabaseSeeder::class);
    });

    it('C5: ผู้ใหญ่ 1 + เด็กเล็ก 3 คน ราคาและที่นั่งในหน้าสรุปตามที่ติ๊ก และ fingerprint เปลี่ยนตามการติ๊ก', function () {
        $trip = c2OutTrip()->load('route');
        $adult = (int) $trip->price;
        $child = (int) ($trip->route->child_price ?? $adult);
        $base = ['children' => '3', 'ages' => '1,3,4'];

        $cases = ['' => [$adult, 1], '1' => [$adult + $child, 2], '0,1,2' => [$adult + 3 * $child, 4]];
        $fps = [];
        foreach ($cases as $buy => [$total, $seats]) {
            $c = c2Summary(c2Query($base + ($buy === '' ? [] : ['buy' => (string) $buy])));
            expect($c->get('shownTotal'))->toBe($total)->and(c2Call($c, 'seatsNeeded'))->toBe($seats);
            $fps[] = c2Call($c, 'fingerprint');
        }
        expect(array_unique($fps))->toHaveCount(3);
    });
});
