<?php

use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Passengers;
use App\Models\Booking;
use App\Models\BookingLeg;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * ระยะ C4: หน้าแอดมิน (ภาพรวม/ผู้โดยสารตามรอบ/รายละเอียดการจอง) แสดง "จำนวนคน" (headcount รวมเด็กเล็กนั่งตัก)
 * ส่วนที่นั่งที่กันไว้ (booking_legs.passengers, seats_taken) และยอดเงินต้องไม่เปลี่ยน
 * ข้อมูลเก่าที่ headcount เป็น null ถอยไปใช้ passengers
 */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-14 06:00', 'Asia/Bangkok'));
    $this->staff = User::forceCreate(['name' => 'เจ้าหน้าที่ C4', 'email' => 'c4-staff@example.test', 'password' => bcrypt('x'), 'role' => 'staff']);
});

function c4Trip(): Trip
{
    $island = Island::create(['name' => 'เกาะ C4', 'slug' => 'c4-test']);
    $a = Port::create(['name' => 'ท่า C4 A']);
    $b = Port::create(['name' => 'ท่า C4 B', 'island_id' => $island->id]);
    $route = Route::create(['origin_port_id' => $a->id, 'destination_port_id' => $b->id, 'island_id' => $island->id, 'duration_minutes' => 60, 'child_price' => 400]);
    $day = now()->addDays(3)->startOfDay();
    $trip = Trip::create(['route_id' => $route->id, 'departs_at' => $day->copy()->setTime(8, 0), 'arrives_at' => $day->copy()->setTime(9, 0), 'price' => 600, 'capacity' => 10]);
    // ย้ายรอบมาเป็น "วันนี้" หลังจอง (ไม่แตะที่นั่ง) เพื่อให้ Dashboard เห็น
    return $trip;
}

function c4Book(Trip $trip, int $pax, array $ages): Booking
{
    return app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => $pax, 'child_ages' => $ages, 'child_buy' => [],
        'contact_name' => 'ผู้จอง C4', 'contact_phone' => '0810000000', 'contact_email' => 'c4@example.test',
        'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

function c4Today(Trip $trip): void
{
    $trip->update(['departs_at' => now()->setTime(20, 0), 'arrives_at' => now()->setTime(21, 0)]);
}

it('C4: ผู้ใหญ่ 2 + เด็กเล็กฟรี 1 = 3 คน 2 ที่นั่ง — ภาพรวม/ผู้โดยสาร/รายละเอียดแสดง 3 คน ที่นั่งและยอดเงินไม่เปลี่ยน', function () {
    $trip = c4Trip();
    $b = c4Book($trip, 3, [2]);
    $b->update(['booking_status' => 'confirmed']);
    c4Today($trip);
    $leg = $b->fresh()->legs->first();

    expect([$leg->passengers, $leg->headcount, $leg->people()])->toBe([2, 3, 3])
        ->and($trip->fresh()->seats_taken)->toBe(2)
        ->and($b->total_amount)->toBe(1200);

    $dash = Livewire::actingAs($this->staff)->test(Dashboard::class);
    $dash->assertViewHas('confirmedToday', 3)->assertViewHas('confirmed', fn ($c) => (int) $c[$trip->id] === 3);

    Livewire::actingAs($this->staff)->test(Passengers::class)
        ->assertViewHas('confirmedPax', 3)
        ->assertSee('(ใช้ 2 ที่นั่ง)')
        ->assertSeeHtml('<span class="block text-sm font-normal text-slate-600">(ใช้ 2 ที่นั่ง)</span>')
        ->assertSee('2/10'); // การ์ดที่นั่งที่กันไว้ ยังเป็นที่นั่ง

    $this->actingAs($this->staff)->get(route('admin.bookings.show', $b))->assertOk()
        ->assertSee('(3 คน · 2 ที่นั่ง)')->assertSee('(3 คน)');

    // ที่นั่ง/ยอดเงินไม่ถูกแตะ
    expect($trip->fresh()->seats_taken)->toBe(2)->and($b->fresh()->total_amount)->toBe(1200)->and($leg->fresh()->passengers)->toBe(2);
});

it('C4: ไม่มีเด็กนั่งตัก (ที่นั่ง = คน) ไม่ต่อท้าย "(ใช้ M ที่นั่ง)" และตัวเลขเท่าเดิม', function () {
    $trip = c4Trip();
    $b = c4Book($trip, 2, []);
    $b->update(['booking_status' => 'confirmed']);
    c4Today($trip);

    Livewire::actingAs($this->staff)->test(Dashboard::class)->assertViewHas('confirmedToday', 2);
    Livewire::actingAs($this->staff)->test(Passengers::class)
        ->assertViewHas('confirmedPax', 2)->assertDontSee('ที่นั่ง)');
    $this->actingAs($this->staff)->get(route('admin.bookings.show', $b))->assertSee('(2 คน · 2 ที่นั่ง)');
});

it('C4: ข้อมูลเก่าที่ headcount เป็น null ใช้ passengers ทั้ง people() และ SUM ของภาพรวม', function () {
    $trip = c4Trip();
    $b = c4Book($trip, 3, [2]);
    $b->update(['booking_status' => 'confirmed']);
    c4Today($trip);
    DB::table('booking_legs')->where('booking_id', $b->id)->update(['headcount' => null]);
    $leg = $b->fresh()->legs->first();

    expect($leg->headcount)->toBeNull()->and($leg->people())->toBe(2)->and($leg->seatsNote())->toBe('');
    Livewire::actingAs($this->staff)->test(Dashboard::class)->assertViewHas('confirmedToday', 2);
    Livewire::actingAs($this->staff)->test(Passengers::class)->assertViewHas('confirmedPax', 2)->assertDontSee('ที่นั่ง)');
});

it('C4: การจองรอโอนไม่นับใน "ยืนยันแล้ว" แต่แสดงในตารางรายรอบด้วยจำนวนคน', function () {
    $trip = c4Trip();
    $b = c4Book($trip, 3, [2]); // pending
    c4Today($trip);

    Livewire::actingAs($this->staff)->test(Dashboard::class)->assertViewHas('confirmedToday', 0);
    Livewire::actingAs($this->staff)->test(Passengers::class)
        ->assertViewHas('confirmedPax', 0)->assertSee($b->reference)->assertSee('(ใช้ 2 ที่นั่ง)');
});

it('C4: BookingLeg::people()/seatsNote() และ PEOPLE_SQL ระบุชื่อตารางเต็ม', function (?int $headcount, int $seats, int $people, string $note) {
    $leg = new BookingLeg(['passengers' => $seats, 'headcount' => $headcount]);

    expect($leg->people())->toBe($people)->and($leg->seatsNote())->toBe($note);
})->with([
    'คน 3 ที่นั่ง 2' => [3, 2, 3, '(ใช้ 2 ที่นั่ง)'],
    'headcount null ใช้ที่นั่ง' => [null, 2, 2, ''],
    'เท่ากัน' => [2, 2, 2, ''],
]);

it('C4: PEOPLE_SQL ใช้ชื่อตาราง booking_legs เต็มทั้งสองคอลัมน์', function () {
    expect(BookingLeg::PEOPLE_SQL)->toBe('COALESCE(booking_legs.headcount, booking_legs.passengers)');
});
