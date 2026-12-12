<?php

use App\Models\Booking;
use App\Models\BookingLeg;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Services\BookingService;
use App\Support\FerrySettings;
use Illuminate\Support\Facades\Schema;

/*
 * migration กฎเด็กเล็ก: เพิ่มคอลัมน์ nullable เท่านั้น แถวเดิมได้ headcount = passengers
 * การจองเดิม (กฎเดิม: เด็กทุกอายุใช้ที่นั่ง) ไม่เปลี่ยนที่นั่งที่กันไว้ ยอดเงิน หรือรายการราคา
 * แม้เปลี่ยน "อายุเริ่มเก็บเงิน" ภายหลัง
 */
function csMigration(): object
{
    return require database_path('migrations/2026_12_12_000002_add_child_seat_columns.php');
}

/** ไป-กลับ ผู้ใหญ่ 600 เด็ก 400 ความจุ 10 */
function csTrips(): array
{
    $island = Island::create(['name' => 'เกาะเด็กเล็ก', 'slug' => 'lap-test']);
    $a = Port::create(['name' => 'ท่าเด็กเล็ก A']);
    $b = Port::create(['name' => 'ท่าเด็กเล็ก B', 'island_id' => $island->id]);
    $go = Route::create(['origin_port_id' => $a->id, 'destination_port_id' => $b->id, 'island_id' => $island->id, 'duration_minutes' => 60, 'child_price' => 400]);
    $back = Route::create(['origin_port_id' => $b->id, 'destination_port_id' => $a->id, 'island_id' => $island->id, 'duration_minutes' => 60, 'child_price' => 400]);
    $day = now()->addDays(3)->startOfDay();
    $out = Trip::create(['route_id' => $go->id, 'departs_at' => $day->copy()->setTime(8, 0), 'arrives_at' => $day->copy()->setTime(9, 0), 'price' => 600, 'capacity' => 10]);
    $ret = Trip::create(['route_id' => $back->id, 'departs_at' => $day->copy()->setTime(15, 0), 'arrives_at' => $day->copy()->setTime(16, 0), 'price' => 600, 'capacity' => 10]);

    return [$out, $ret];
}

function csBook(Trip $out, ?Trip $ret, int $pax, array $ages): Booking
{
    return app(BookingService::class)->create([
        'outbound_trip_id' => $out->id, 'return_trip_id' => $ret?->id, 'passengers' => $pax, 'child_ages' => $ages,
        'contact_name' => 'ผู้จองเดิม', 'contact_phone' => '0810000000', 'contact_email' => 'old@example.test',
        'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

/** ภาพรวมที่ต้องไม่เปลี่ยน: ยอด ที่นั่งที่กันไว้ของรอบ และค่าที่แช่แข็งของทุกขา */
function csSnapshot(Booking $b, Trip ...$trips): array
{
    $b = $b->fresh('legs');

    return [
        'total' => $b->total_amount,
        'passengers' => $b->passengers,
        'seats_taken' => array_map(fn (Trip $t) => $t->fresh()->seats_taken, $trips),
        'legs' => $b->legs->map(fn (BookingLeg $l) => [
            $l->passengers, $l->amount, $l->adults, $l->unit_price, $l->children_paid, $l->child_unit_price, $l->children_free, $l->priceLines(),
        ])->all(),
    ];
}

it('เพิ่มคอลัมน์ nullable และ down/up ได้ โดยคอลัมน์เดิมยังอยู่ครบ', function () {
    expect(Schema::hasColumn('booking_legs', 'headcount'))->toBeTrue()
        ->and(Schema::hasColumns('bookings', ['child_seats', 'child_charge_start_age']))->toBeTrue();

    csMigration()->down();
    expect(Schema::hasColumn('booking_legs', 'headcount'))->toBeFalse()
        ->and(Schema::hasColumn('bookings', 'child_seats'))->toBeFalse()
        ->and(Schema::hasColumn('bookings', 'child_charge_start_age'))->toBeFalse()
        ->and(Schema::hasColumns('booking_legs', ['passengers', 'amount', 'children_free']))->toBeTrue()
        ->and(Schema::hasColumns('bookings', ['passengers', 'child_ages', 'total_amount']))->toBeTrue();

    csMigration()->up();
    expect(Schema::hasColumn('booking_legs', 'headcount'))->toBeTrue();
});

it('การจองเดิม: แถวขาเดิมได้ headcount = passengers และที่นั่ง/ยอดเงินไม่เปลี่ยน แม้เปลี่ยนอายุเริ่มเก็บเงินภายหลัง', function () {
    csMigration()->down();
    [$out, $ret] = csTrips();
    // กฎเดิม: ผู้ใหญ่ 1 + เด็ก 4 ขวบ (ฟรี แต่ใช้ที่นั่ง) + เด็ก 8 ขวบ ไป-กลับ
    $b = csBook($out, $ret, 3, [4, 8]);
    $before = csSnapshot($b, $out, $ret);
    expect($before['total'])->toBe((600 + 400) * 2)->and($before['seats_taken'])->toBe([3, 3]);

    csMigration()->up();
    expect($b->fresh()->legs->pluck('headcount')->all())->toBe([3, 3])
        ->and($b->fresh()->child_seats)->toBeNull()
        ->and($b->fresh()->child_charge_start_age)->toBeNull()
        ->and(csSnapshot($b, $out, $ret))->toBe($before);

    // เปลี่ยนเกณฑ์ภายหลัง: การจองเดิมไม่ถูกคำนวณใหม่
    FerrySettings::setChildChargeStartAge(3);
    expect(csSnapshot($b, $out, $ret))->toBe($before);
    FerrySettings::setChildChargeStartAge(12);
    expect(csSnapshot($b, $out, $ret))->toBe($before);

    // ยกเลิก: คืนที่นั่งตามที่กันไว้เดิม (3 ต่อขา) ครบ
    app(BookingService::class)->release($b, 'cancelled');
    expect($out->fresh()->seats_taken)->toBe(0)->and($ret->fresh()->seats_taken)->toBe(0)
        ->and($b->fresh()->total_amount)->toBe($before['total']);
});

it('การจองที่สร้างระหว่าง C1 (headcount ยังว่าง) ได้ค่าจาก passengers เมื่อ down/up migration ใหม่', function () {
    [$out] = csTrips();
    $b = csBook($out, null, 2, []);
    $leg = $b->legs->first();
    expect($leg->fresh()->headcount)->toBeNull(); // ระยะ C1 การจองใหม่ยังไม่เขียน headcount (ต่อในระยะ C2)

    BookingLeg::whereKey($leg->id)->update(['headcount' => 5]);
    csMigration()->down();
    csMigration()->up();
    expect($leg->fresh()->headcount)->toBe(2); // down ลบคอลัมน์ทิ้ง up ใหม่ backfill จาก passengers
});
