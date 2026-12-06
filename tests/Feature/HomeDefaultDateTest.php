<?php

use App\Livewire\Home;
use App\Models\Island;
use App\Models\Route;
use App\Models\Trip;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

// วันเดินทางตั้งต้นของฟอร์มค้นหาหน้าแรก = วันแรกที่มีรอบเปิดขายและยังไม่ออกเดินทาง (ไม่ใช่ "วันนี้" เสมอไป)

beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    // เหลือเฉพาะรอบที่เทสต์สร้างเอง
    Trip::query()->delete();
});

function hdRoute(): Route
{
    $island = Island::where('is_active', true)->orderBy('sort_order')->orderBy('id')->first();

    return Route::where('is_active', true)->where('island_id', $island->id)->firstOrFail();
}

function hdTrip(string $when, string $status = 'open', ?Route $route = null): Trip
{
    $route ??= hdRoute();
    $departs = Carbon::parse($when, 'Asia/Bangkok');

    return Trip::create([
        'route_id' => $route->id, 'departs_at' => $departs, 'arrives_at' => $departs->copy()->addMinutes(90),
        'price' => 600, 'capacity' => 40, 'seats_taken' => 0, 'status' => $status, 'provider' => 'ทดสอบ',
    ]);
}

it('uses today when there is still a trip today', function () {
    $this->travelTo(Carbon::parse('2026-12-08 07:00', 'Asia/Bangkok'));
    hdTrip('2026-12-08 11:00');
    hdTrip('2026-12-09 11:00');
    $c = Livewire::test(Home::class);
    $c->assertSet('departDate', '2026-12-08')->assertSet('returnDate', '2026-12-09');
});

it('moves to the next day with a trip when today is past the last departure', function () {
    $this->travelTo(Carbon::parse('2026-12-08 15:00', 'Asia/Bangkok'));
    hdTrip('2026-12-08 14:00'); // ออกไปแล้ว
    hdTrip('2026-12-10 08:30');
    Livewire::test(Home::class)->assertSet('departDate', '2026-12-10')->assertSet('returnDate', '2026-12-11');
});

it('skips closed trips and trips of inactive routes', function () {
    $this->travelTo(Carbon::parse('2026-12-08 07:00', 'Asia/Bangkok'));
    hdTrip('2026-12-08 11:00', 'closed');
    $other = Route::where('is_active', true)->where('id', '!=', hdRoute()->id)->first();
    $dead = Route::where('is_active', false)->first();
    if ($dead) {
        hdTrip('2026-12-08 12:00', 'open', $dead);
    }
    hdTrip('2026-12-12 09:00');
    Livewire::test(Home::class)->assertSet('departDate', '2026-12-12');
});

it('leaves the date empty when no trip is on sale at all, and the page still renders', function () {
    $this->travelTo(Carbon::parse('2026-12-08 07:00', 'Asia/Bangkok'));
    hdTrip('2026-12-07 11:00'); // อดีต
    $c = Livewire::test(Home::class)->assertSet('departDate', null)->assertSet('returnDate', null)->assertOk();
    $c->call('search')->assertHasErrors('departDate');
});

it('a date that is already set (e.g. changed by the visitor) is not overwritten', function () {
    $this->travelTo(Carbon::parse('2026-12-08 07:00', 'Asia/Bangkok'));
    hdTrip('2026-12-08 11:00');
    Livewire::test(Home::class)->set('departDate', '2026-12-20')->assertSet('departDate', '2026-12-20');
});
