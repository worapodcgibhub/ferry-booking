<?php

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\BookingLeg;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Services\BookingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * แช่แข็งราคา: ตอนสร้างการจอง เก็บราคาต่อหัวและจำนวนที่คิดเงินไว้กับแต่ละขา (booking_legs)
 * แก้ราคารอบ/ราคาเด็กของเส้นทางทีหลัง การจองเดิมไม่เปลี่ยนยอด และการจองเก่าไม่ถูกคำนวณใหม่
 * ราคาเดโม ผู้ใหญ่ 600 เด็ก 400 ใช้ในเทสต์เท่านั้น
 */

const FREEZE_LEG_COLUMNS = ['adults', 'children_paid', 'children_free', 'child_unit_price'];

function pricingMigration(): object
{
    return require database_path('migrations/2026_12_05_000002_add_child_pricing_columns.php');
}

/** ไป-กลับ ผู้ใหญ่ 600 เด็ก 400 ทั้งสองเส้นทาง */
function freezeTrips(): array
{
    $island = Island::create(['name' => 'เกาะราคา', 'slug' => 'price-test']);
    $a = Port::create(['name' => 'ท่าราคา A']);
    $b = Port::create(['name' => 'ท่าราคา B', 'island_id' => $island->id]);
    $go = Route::create(['origin_port_id' => $a->id, 'destination_port_id' => $b->id, 'island_id' => $island->id, 'duration_minutes' => 60, 'child_price' => 400]);
    $back = Route::create(['origin_port_id' => $b->id, 'destination_port_id' => $a->id, 'island_id' => $island->id, 'duration_minutes' => 60, 'child_price' => 400]);
    $day = now()->addDays(3)->startOfDay();
    $out = Trip::create(['route_id' => $go->id, 'departs_at' => $day->copy()->setTime(8, 0), 'arrives_at' => $day->copy()->setTime(9, 0), 'price' => 600, 'capacity' => 10]);
    $ret = Trip::create(['route_id' => $back->id, 'departs_at' => $day->copy()->setTime(15, 0), 'arrives_at' => $day->copy()->setTime(16, 0), 'price' => 600, 'capacity' => 10]);

    return [$out, $ret, $go, $back];
}

function freezeData(array $o = []): array
{
    return array_merge([
        'passengers' => 3, 'contact_name' => 'ผู้จองราคา', 'contact_phone' => '0810000000',
        'contact_email' => 'price@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ], $o);
}

it('migration เพิ่ม routes.child_price และคอลัมน์ราคาแช่แข็งของ booking_legs แบบ nullable และ down/up ได้', function () {
    expect(Schema::hasColumn('routes', 'child_price'))->toBeTrue()
        ->and(Schema::hasColumns('booking_legs', FREEZE_LEG_COLUMNS))->toBeTrue();

    pricingMigration()->down();
    expect(Schema::hasColumn('routes', 'child_price'))->toBeFalse();
    foreach (FREEZE_LEG_COLUMNS as $col) {
        expect(Schema::hasColumn('booking_legs', $col))->toBeFalse();
    }
    // คอลัมน์เดิมยังอยู่ครบ
    expect(Schema::hasColumns('booking_legs', ['unit_price', 'passengers', 'amount']))->toBeTrue()
        ->and(Schema::hasColumns('trips', ['price']))->toBeTrue();

    pricingMigration()->up();
    expect(Schema::hasColumn('routes', 'child_price'))->toBeTrue()
        ->and(Schema::hasColumns('booking_legs', FREEZE_LEG_COLUMNS))->toBeTrue();
});

it('ไป-กลับ ผู้ใหญ่ 2 + เด็ก 8 ขวบ = 3,200 และเก็บรายละเอียดราคาไว้กับแต่ละขา', function () {
    [$out, $ret] = freezeTrips();
    $b = app(BookingService::class)->create(freezeData([
        'outbound_trip_id' => $out->id, 'return_trip_id' => $ret->id, 'child_ages' => [8],
    ]));

    expect($b->total_amount)->toBe(3200)->and($b->legs)->toHaveCount(2);
    foreach ($b->legs as $leg) {
        expect([$leg->adults, $leg->unit_price, $leg->children_paid, $leg->child_unit_price, $leg->children_free, $leg->passengers, $leg->amount])
            ->toBe([2, 600, 1, 400, 0, 3, 1600]);
    }
    // ทุกคนใช้ที่นั่ง
    expect($out->fresh()->seats_taken)->toBe(3)->and($ret->fresh()->seats_taken)->toBe(3);
});

it('เด็กอายุ 4 ปีไม่คิดเงิน นั่งกับผู้ปกครอง ไม่ใช้ที่นั่ง (C2)', function () {
    [$out] = freezeTrips();
    $b = app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'passengers' => 2, 'child_ages' => [4]]));

    $leg = $b->legs->first();
    expect($b->total_amount)->toBe(600)->and($leg->children_free)->toBe(1)->and($leg->passengers)->toBe(1)
        ->and($out->fresh()->seats_taken)->toBe(1);
});

it('แก้ราคารอบและราคาเด็กของเส้นทางทีหลัง การจองเดิมไม่เปลี่ยนยอด', function () {
    [$out, $ret, $go, $back] = freezeTrips();
    $b = app(BookingService::class)->create(freezeData([
        'outbound_trip_id' => $out->id, 'return_trip_id' => $ret->id, 'child_ages' => [8],
    ]));

    $out->update(['price' => 999]);
    $ret->update(['price' => 999]);
    $go->update(['child_price' => 1]);
    $back->update(['child_price' => 1]);

    $fresh = $b->fresh('legs');
    expect($fresh->total_amount)->toBe(3200)
        ->and($fresh->legs->pluck('unit_price')->all())->toBe([600, 600])
        ->and($fresh->legs->pluck('child_unit_price')->all())->toBe([400, 400])
        ->and($fresh->legs->pluck('amount')->all())->toBe([1600, 1600]);
});

it('การจองแบบเดิมไม่ส่งอายุเด็ก (หน้า /book) ได้ยอดเท่าเดิม: ราคารอบ × จำนวนคน', function () {
    [$out, $ret] = freezeTrips();
    $b = app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'return_trip_id' => $ret->id]));

    expect($b->total_amount)->toBe(3 * 600 * 2)
        ->and($b->legs->first()->adults)->toBe(3)->and($b->legs->first()->children_paid)->toBe(0);
});

it('จำนวนอายุเด็กเกินจำนวนผู้โดยสารถูกปฏิเสธ', function () {
    [$out] = freezeTrips();

    expect(fn () => app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'passengers' => 2, 'child_ages' => [5, 6, 7]])))
        ->toThrow(BookingException::class);
    expect(Booking::count())->toBe(0)->and($out->fresh()->seats_taken)->toBe(0);
});

it('ขาของการจองเก่า (คอลัมน์ใหม่เป็น null) ไม่ถูกคำนวณใหม่ และยังแสดงยอดเดิม', function () {
    [$out] = freezeTrips();
    $b = app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'passengers' => 2]));
    // จำลองการจองก่อนขั้นนี้: ไม่มีรายละเอียดราคาแช่แข็ง ยอดตามสูตรเก่า
    DB::table('booking_legs')->where('booking_id', $b->id)->update(array_fill_keys(FREEZE_LEG_COLUMNS, null) + ['unit_price' => 450, 'amount' => 900]);
    DB::table('bookings')->where('id', $b->id)->update(['total_amount' => 900]);

    $leg = BookingLeg::where('booking_id', $b->id)->first();
    expect($leg->adults)->toBeNull()->and($leg->amount)->toBe(900)
        ->and($leg->priceLines())->toBe([['label' => 'ผู้โดยสาร', 'count' => 2, 'unit' => 450, 'amount' => 900]])
        ->and(Booking::find($b->id)->total_amount)->toBe(900);
});

it('ขาที่แช่แข็งราคาแล้ว แสดงรายการผู้ใหญ่/เด็ก/เด็กเล็กฟรี เฉพาะที่มีจำนวน', function () {
    [$out] = freezeTrips();
    $b = app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'passengers' => 4, 'child_ages' => [3, 9]]));

    expect($b->legs->first()->priceLines())->toBe([
        ['label' => 'ผู้ใหญ่', 'count' => 2, 'unit' => 600, 'amount' => 1200],
        ['label' => 'เด็ก', 'count' => 1, 'unit' => 400, 'amount' => 400],
        ['label' => 'เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง)', 'count' => 1, 'unit' => 0, 'amount' => 0],
    ]);
});

// ---------- แสดงรายละเอียดราคาที่แช่แข็งไว้ ----------

it('หน้ารายละเอียดของแอดมินและหน้าสถานะลูกค้าแสดงรายการผู้ใหญ่/เด็ก/เด็กเล็กฟรีของแต่ละขา', function () {
    $this->withoutVite();
    [$out] = freezeTrips();
    $b = app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'passengers' => 4, 'child_ages' => [3, 9]]));

    $this->actingAs(\App\Models\User::factory()->create(['role' => 'staff']))
        ->get(route('admin.bookings.show', $b))->assertOk()
        ->assertSee('ผู้ใหญ่ 2 × 600 = 1,200 บาท')->assertSee('เด็ก 1 × 400 = 400 บาท')->assertSee('เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง) 1 × 0 = 0 บาท')
        ->assertDontSee('600 × 4 คน');

    $this->get(route('booking.show', $b->access_token))->assertOk()
        ->assertSee('ผู้ใหญ่ 2 × 600 = 1,200 บาท')->assertSee('เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง) 1 × 0 = 0 บาท');
});

it('การจองเก่าที่ไม่มีรายละเอียดราคา ยังแสดงแบบเดิม ราคา × จำนวนคน', function () {
    $this->withoutVite();
    [$out] = freezeTrips();
    $b = app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'passengers' => 2]));
    DB::table('booking_legs')->where('booking_id', $b->id)->update(array_fill_keys(FREEZE_LEG_COLUMNS, null));

    $this->actingAs(\App\Models\User::factory()->create(['role' => 'staff']))
        ->get(route('admin.bookings.show', $b))->assertOk()->assertSee('ผู้โดยสาร 2 × 600 = 1,200 บาท');
    $this->get(route('booking.show', $b->access_token))->assertOk()->assertSee('ผู้โดยสาร 2 × 600 = 1,200 บาท');
});

// ---------- ตรวจข้อมูลฝั่งเซิร์ฟเวอร์ (แก้หลังรีวิวขั้นที่ 5) ----------

it('อายุเด็กที่ไม่ใช่จำนวนเต็ม 0–120 ถูกปฏิเสธก่อนกันที่นั่งหรือออกเลข', function (mixed $ages) {
    [$out] = freezeTrips();

    expect(fn () => app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'passengers' => 3, 'child_ages' => $ages])))
        ->toThrow(BookingException::class, 'อายุเด็ก');
    expect(Booking::count())->toBe(0)->and($out->fresh()->seats_taken)->toBe(0)
        ->and(DB::table('booking_reference_counters')->count())->toBe(0);
})->with([
    'null' => [[null]],
    'ข้อความ' => [['abc']],
    'สตริงว่าง' => [['']],
    'ติดลบ' => [[-1]],
    'สตริงติดลบ' => [['-1']],
    'ทศนิยม' => [[4.5]],
    'สตริงทศนิยม' => [['4.5']],
    'float จำนวนเต็ม' => [[4.0]],
    'bool' => [[true]],
    'เกิน 120' => [[121]],
    'array ซ้อน' => [[[5]]],
    'ไม่ใช่ array' => ['8'],
]);

it('อายุเด็กที่เป็นจำนวนเต็มหรือสตริงตัวเลขล้วนในช่วง 0–120 รับได้', function () {
    [$out] = freezeTrips();
    $b = app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'passengers' => 4, 'child_ages' => [0, '8', 120]]));

    // 120 ปีนับเป็นผู้ใหญ่: ผู้ใหญ่ 2 × 600 + เด็ก 1 × 400 + เด็กเล็กฟรี 1
    expect($b->child_ages)->toBe([0, 8, 120])->and($b->total_amount)->toBe(1600);
});

it('ต้องมีผู้ใหญ่ (ตามกติกาอายุ) อย่างน้อย 1 คน', function () {
    [$out] = freezeTrips();

    expect(fn () => app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'passengers' => 2, 'child_ages' => [1, 2]])))
        ->toThrow(BookingException::class, 'ต้องมีผู้ใหญ่ (อายุ 12 ปีขึ้นไป) อย่างน้อย 1 คน');
    expect(fn () => app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'passengers' => 1, 'child_ages' => [11]])))
        ->toThrow(BookingException::class, 'ต้องมีผู้ใหญ่');
    expect(Booking::count())->toBe(0)->and($out->fresh()->seats_taken)->toBe(0);

    // ทุกคนแจ้งเป็นเด็ก แต่คนหนึ่งอายุ 12 ปี นับเป็นผู้ใหญ่ จึงจองได้
    $b = app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'passengers' => 2, 'child_ages' => [12, 3]]));
    expect($b->total_amount)->toBe(600)->and($b->legs->first()->adults)->toBe(1);
});

it('ข้อความผู้ใหญ่ขั้นต่ำใช้อายุจาก config', function () {
    config(['ferry.child_max_age' => 9]);
    [$out] = freezeTrips();

    expect(fn () => app(BookingService::class)->create(freezeData(['outbound_trip_id' => $out->id, 'passengers' => 1, 'child_ages' => [9]])))
        ->toThrow(BookingException::class, 'ต้องมีผู้ใหญ่ (อายุ 10 ปีขึ้นไป) อย่างน้อย 1 คน');
});
