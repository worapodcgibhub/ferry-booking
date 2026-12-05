<?php

use App\Livewire\BookingFlow;
use App\Models\Booking;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Services\BookingService;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/*
 * คอลัมน์ใหม่ของ bookings สำหรับข้อมูลผู้จอง (ขั้นที่ 4 ของ wizard)
 * ทุกคอลัมน์เป็น nullable/มี default การจองเดิมและฟอร์ม /book เดิมต้องทำงานเหมือนเดิม
 */

const BOOKER_COLUMNS = ['emergency_phone', 'arrival_by', 'has_pet', 'dropoff_place', 'pickup_place', 'child_ages'];

function bookerMigration(): object
{
    return require database_path('migrations/2026_12_05_000001_add_booker_details_to_bookings_table.php');
}

/** รอบเรือขาไป/กลับของเส้นทางทดสอบ (ชื่อไม่ชนกับ fixture ของไฟล์อื่น) */
function bookerTrips(): array
{
    $island = Island::create(['name' => 'เกาะผู้จอง', 'slug' => 'booker-test']);
    $a = Port::create(['name' => 'ท่าผู้จอง A']);
    $b = Port::create(['name' => 'ท่าผู้จอง B', 'island_id' => $island->id]);
    $go = Route::create(['origin_port_id' => $a->id, 'destination_port_id' => $b->id, 'island_id' => $island->id, 'duration_minutes' => 60]);
    $back = Route::create(['origin_port_id' => $b->id, 'destination_port_id' => $a->id, 'island_id' => $island->id, 'duration_minutes' => 60]);
    $day = now()->addDays(3)->startOfDay();
    $out = Trip::create(['route_id' => $go->id, 'departs_at' => $day->copy()->setTime(8, 0), 'arrives_at' => $day->copy()->setTime(9, 0), 'price' => 450, 'capacity' => 10]);
    $ret = Trip::create(['route_id' => $back->id, 'departs_at' => $day->copy()->setTime(15, 0), 'arrives_at' => $day->copy()->setTime(16, 0), 'price' => 500, 'capacity' => 10]);

    return [$out, $ret, $go];
}

function bookerData(array $o = []): array
{
    return array_merge([
        'passengers' => 2, 'contact_name' => 'ผู้จองทดสอบ', 'contact_phone' => '0810000000',
        'contact_email' => 'booker@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ], $o);
}

it('migration เพิ่มคอลัมน์ข้อมูลผู้จองใน bookings และย้อนกลับ (down) แล้วขึ้นใหม่ได้', function () {
    expect(Schema::hasColumns('bookings', BOOKER_COLUMNS))->toBeTrue();

    bookerMigration()->down();
    foreach (BOOKER_COLUMNS as $col) {
        expect(Schema::hasColumn('bookings', $col))->toBeFalse();
    }
    // คอลัมน์เดิมยังอยู่ครบ
    expect(Schema::hasColumns('bookings', ['contact_name', 'contact_phone', 'contact_email', 'passengers', 'total_amount']))->toBeTrue();

    bookerMigration()->up();
    expect(Schema::hasColumns('bookings', BOOKER_COLUMNS))->toBeTrue();
});

it('BookingService เก็บข้อมูลผู้จองใหม่ได้ (เบอร์ฉุกเฉินเก็บแบบ normalize)', function () {
    [$out, $ret] = bookerTrips();
    $b = app(BookingService::class)->create(bookerData([
        'outbound_trip_id' => $out->id, 'return_trip_id' => $ret->id, 'passengers' => 3,
        'emergency_phone' => '089-123-4567', 'arrival_by' => 'plane', 'has_pet' => true,
        'dropoff_place' => ' รีสอร์ตริมทะเล ', 'pickup_place' => 'บ้านพักชายหาด', 'child_ages' => [4, 9],
    ]))->fresh();

    expect($b->emergency_phone)->toBe('0891234567')
        ->and($b->arrival_by)->toBe('plane')
        ->and($b->has_pet)->toBeTrue()
        ->and($b->dropoff_place)->toBe('รีสอร์ตริมทะเล')
        ->and($b->pickup_place)->toBe('บ้านพักชายหาด')
        ->and($b->child_ages)->toBe([4, 9])
        // ขั้นที่ 5 คิดราคาตามอายุ: เด็ก 4 ปีฟรี, 9 ปีราคาเด็ก (เส้นทางไม่ได้ตั้ง child_price = ราคาผู้ใหญ่)
        ->and($b->total_amount)->toBe((450 + 500) * 2);
});

it('การจองแบบเดิม (ไม่ส่งฟิลด์ใหม่) ได้ค่าว่าง/ค่าเริ่มต้น และยอดเหมือนเดิม', function () {
    [$out] = bookerTrips();
    $b = app(BookingService::class)->create(bookerData(['outbound_trip_id' => $out->id]))->fresh();

    expect($b->emergency_phone)->toBeNull()
        ->and($b->arrival_by)->toBeNull()
        ->and($b->has_pet)->toBeFalse()
        ->and($b->dropoff_place)->toBeNull()
        ->and($b->pickup_place)->toBeNull()
        ->and($b->child_ages)->toBeNull()
        ->and($b->contact_phone)->toBe('0810000000')
        ->and($b->total_amount)->toBe(900)
        ->and($out->fresh()->seats_taken)->toBe(2);
});

it('การจองแบบเดิมยังทำงานบนฐานที่ยังไม่ได้รัน migration ใหม่ (ไม่เขียนคอลัมน์ใหม่ถ้าไม่ได้ส่งมา)', function () {
    bookerMigration()->down();
    [$out] = bookerTrips();
    $b = app(BookingService::class)->create(bookerData(['outbound_trip_id' => $out->id]));

    expect($b->exists)->toBeTrue()->and($b->total_amount)->toBe(900);
});

it('ฟอร์มจองเดิม /book ยังสร้างการจองได้เหมือนเดิม', function () {
    [$out, , $go] = bookerTrips();
    Livewire::test(BookingFlow::class, ['origin' => $go->origin_port_id, 'dest' => $go->destination_port_id, 'date' => $out->departs_at->toDateString(), 'pax' => 2])
        ->call('chooseOutbound', $out->id)
        ->set('contactName', 'ลูกค้าฟอร์มเดิม')->set('contactPhone', '081-111-2222')->set('contactEmail', 'old@example.test')
        ->call('submit')
        ->assertRedirect();

    $b = Booking::firstWhere('contact_name', 'ลูกค้าฟอร์มเดิม');
    expect($b->contact_phone)->toBe('081-111-2222') // ฟอร์มเดิมเก็บเบอร์ตามที่กรอก (ไม่เปลี่ยนพฤติกรรม)
        ->and($b->total_amount)->toBe(900)
        ->and($b->has_pet)->toBeFalse()
        ->and($b->child_ages)->toBeNull();
});
