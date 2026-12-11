<?php

use App\Models\Booking;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Services\BookingService;
use App\Services\DemoCatalog;
use App\Services\TripExtender;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;

// ข้อมูลเดโม: รันซ้ำได้ ไม่ลบ ไม่แตะเที่ยวที่มีการจองผูกอยู่ และ ferry:extend-trips สร้างเฉพาะเที่ยวใหม่

beforeEach(function () {
    // ตรึงเวลาก่อนวันเริ่มข้อมูลเดโม ไม่งั้นเที่ยว 8 ธ.ค. กลายเป็นอดีตและจองไม่ได้
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
    $this->from = Carbon::create(2026, 12, 8);
});

function snapshot(): array
{
    return [
        'islands' => Island::count(), 'ports' => Port::count(), 'routes' => Route::count(), 'trips' => Trip::count(),
        'trip_data' => Trip::orderBy('id')->get(['id', 'price', 'capacity', 'seats_taken', 'status'])->toJson(),
        'active' => [Island::where('is_active', true)->pluck('slug')->all(), Port::where('is_active', true)->pluck('name')->all(), Route::where('is_active', true)->count()],
    ];
}

function sokKoodTrip(string $date, string $time): Trip
{
    $sok = Port::where('name', DemoCatalog::MAINLAND_PORT)->firstOrFail();
    $route = Route::where('origin_port_id', $sok->id)->whereHas('destination', fn ($q) => $q->where('name', 'ท่าเรือเกาะกูด'))->firstOrFail();

    return Trip::where('route_id', $route->id)->where('departs_at', "$date $time:00")->firstOrFail();
}

it('ใส่ข้อมูลเดโม: ท่าแหลมศอก 4 เส้นทางใหม่ ราคา 600/400 และปิดของเก่าโดยไม่ลบ', function () {
    $oldRoutes = Route::count();
    $oldTrips = Trip::count();

    app(DemoCatalog::class)->install($this->from, 60);

    $sok = Port::where('name', DemoCatalog::MAINLAND_PORT)->firstOrFail();
    $new = Route::where('origin_port_id', $sok->id)->orWhere('destination_port_id', $sok->id)->get();
    expect($new)->toHaveCount(4)->and($new->every(fn ($r) => $r->is_active && $r->child_price === 400))->toBeTrue()
        ->and(Route::count())->toBe($oldRoutes + 4)->and(Trip::where('status', 'closed')->count())->toBeGreaterThan(0);
    expect(Route::where('is_active', true)->count())->toBe(4)
        ->and(Island::where('is_active', true)->pluck('slug')->sort()->values()->all())->toBe(['koh-kood', 'koh-mak'])
        ->and(Port::where('is_active', true)->pluck('name')->sort()->values()->all())->toBe(['ท่าเรือเกาะกูด', 'ท่าเรือเกาะหมาก', 'ท่าเรือแหลมศอก']);
    expect(Trip::whereIn('route_id', $new->pluck('id'))->pluck('price')->unique()->all())->toBe([600])
        ->and(Trip::count())->toBeGreaterThan($oldTrips);

    // 60 วัน: 8 ธ.ค. – 5 ก.พ. ; (3+3+2+2) เที่ยวต่อวัน
    $trips = Trip::whereIn('route_id', $new->pluck('id'))->get();
    expect($trips)->toHaveCount(60 * 10)->and($trips->min('departs_at')->toDateString())->toBe('2026-12-08')
        ->and($trips->max('departs_at')->toDateString())->toBe('2027-02-05');
});

it('เที่ยวสถานการณ์: 9 ธ.ค. 11:00 เหลือ 2 ที่ และ 10 ธ.ค. 11:00 เต็ม', function () {
    app(DemoCatalog::class)->install($this->from, 60);

    $near = sokKoodTrip('2026-12-09', '11:00');
    $full = sokKoodTrip('2026-12-10', '11:00');
    expect($near->seats_left)->toBe(2)->and($near->capacity)->toBe(40)->and($full->seats_left)->toBe(0)
        ->and(sokKoodTrip('2026-12-09', '14:00')->seats_taken)->toBe(0);
});

it('รันซ้ำสองรอบ: ผลเท่าเดิม ไม่สร้างซ้ำ ไม่ลบ', function () {
    $catalog = app(DemoCatalog::class);
    $catalog->install($this->from, 60);
    $first = snapshot();
    $r = $catalog->install($this->from, 60);

    expect(snapshot())->toBe($first)->and($r['trips_created'])->toBe(0);
});

it('ไม่ทับค่าที่ผู้ดูแลแก้แล้ว และไม่แตะเที่ยวที่มีการจองผูกอยู่', function () {
    $catalog = app(DemoCatalog::class);
    $catalog->install($this->from, 60);
    $sok = Port::where('name', DemoCatalog::MAINLAND_PORT)->firstOrFail();
    Route::where('origin_port_id', $sok->id)->update(['child_price' => 350]);
    Trip::where('route_id', Route::where('origin_port_id', $sok->id)->value('id'))->update(['price' => 700]);

    // มีคนจองเที่ยวใกล้เต็มจริง 1 ที่ ที่นั่งต้องไม่ถูกตั้งกลับ
    $near = sokKoodTrip('2026-12-09', '11:00');
    $b = app(BookingService::class)->create([
        'outbound_trip_id' => $near->id, 'passengers' => 1, 'contact_name' => 'ลูกค้า', 'contact_phone' => '0812345678',
        'contact_email' => 'd@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
    $near->update(['seats_taken' => 39]);
    // และเที่ยวเก่าที่มีการจองผูกอยู่ต้องยังเปิดขายเหมือนเดิม (ถ้ามี seats_taken)
    $catalog->install($this->from, 60);

    expect($near->fresh()->seats_taken)->toBe(39)
        ->and(Route::where('origin_port_id', $sok->id)->pluck('child_price')->unique()->all())->toBe([350])
        ->and(Trip::where('route_id', Route::where('origin_port_id', $sok->id)->value('id'))->pluck('price')->unique()->all())->toBe([700])
        ->and(Booking::find($b->id))->not->toBeNull();
});

it('เที่ยวเก่าที่มีการจองผูกอยู่ไม่ถูกปิดการขาย', function () {
    $oldTrip = Trip::where('route_id', 1)->where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();
    app(BookingService::class)->create([
        'outbound_trip_id' => $oldTrip->id, 'passengers' => 2, 'contact_name' => 'ลูกค้าเก่า', 'contact_phone' => '0812345678',
        'contact_email' => 'o@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);

    app(DemoCatalog::class)->install($this->from, 30);

    expect($oldTrip->fresh()->status)->toBe('open')->and($oldTrip->fresh()->seats_taken)->toBe(2)
        ->and(Route::find(1)->is_active)->toBeFalse() // ปิดเส้นทาง แต่ไม่ลบ
        ->and(Booking::count())->toBe(1);
});

it('extend-trips: เติมเฉพาะเที่ยวใหม่ ไม่แก้ราคา/ที่นั่ง/สถานะของเที่ยวเดิม รวมเที่ยวใกล้เต็มและเต็ม', function () {
    app(DemoCatalog::class)->install($this->from, 20); // 8–27 ธ.ค.
    $near = sokKoodTrip('2026-12-09', '11:00');
    $full = sokKoodTrip('2026-12-10', '11:00');
    $near->update(['price' => 650]); // ผู้ดูแลแก้ราคาเที่ยวนี้เอง
    $closed = sokKoodTrip('2026-12-12', '14:00');
    $closed->update(['status' => 'closed']);
    $before = Trip::orderBy('id')->get()->keyBy('id')->map(fn ($t) => $t->only(['price', 'capacity', 'seats_taken', 'status', 'departs_at']));

    $n = app(TripExtender::class)->extend(Carbon::create(2026, 12, 8), 60);

    expect($n)->toBe(40 * 10); // 28 ธ.ค. – 5 ก.พ. = 40 วัน × 10 เที่ยว
    foreach ($before as $id => $row) {
        expect(Trip::find($id)->only(['price', 'capacity', 'seats_taken', 'status', 'departs_at']))->toEqual($row);
    }
    expect($near->fresh()->price)->toBe(650)->and($near->fresh()->seats_left)->toBe(2)
        ->and($full->fresh()->seats_left)->toBe(0)->and($closed->fresh()->status)->toBe('closed');
    // เที่ยวใหม่ใช้ราคาเดียวกับเที่ยวสุดท้าย และต้องไม่ใช่ใกล้เต็ม
    $newTrip = sokKoodTrip('2026-12-30', '11:00');
    expect($newTrip->price)->toBe(600)->and($newTrip->seats_taken)->toBe(0)->and($newTrip->status)->toBe('open');
    // รันซ้ำไม่สร้างเพิ่ม
    expect(app(TripExtender::class)->extend(Carbon::create(2026, 12, 8), 60))->toBe(0);
});

it('extend-trips: ข้ามเส้นทางที่ปิดอยู่ และคำสั่ง artisan ตรวจค่า --days', function () {
    app(DemoCatalog::class)->install($this->from, 10);
    $oldCount = Trip::where('route_id', 1)->count();

    $this->artisan('ferry:extend-trips', ['--days' => 0])->assertFailed();
    $this->artisan('ferry:extend-trips', ['--days' => 30])->assertSuccessful();

    expect(Trip::where('route_id', 1)->count())->toBe($oldCount); // เส้นทางเก่าปิดอยู่ ไม่ถูกเติม
});

it('คำสั่ง ferry:demo-data ใช้งานได้และรับวันที่ผิดรูปแบบอย่างปลอดภัย', function () {
    $this->artisan('ferry:demo-data', ['--from' => 'ไม่ใช่วัน'])->assertFailed();
    $this->artisan('ferry:demo-data', ['--from' => '2026-12-08', '--days' => 5])->assertSuccessful();
    expect(Port::where('name', DemoCatalog::MAINLAND_PORT)->exists())->toBeTrue();
});

it('/book เก่าจองขาแรกออกจากเกาะ (กูด→แหลมศอก, หมาก→แหลมศอก) ได้ ราคา 600 และเลข BK', function () {
    app(DemoCatalog::class)->install($this->from, 10);
    $sok = Port::where('name', DemoCatalog::MAINLAND_PORT)->firstOrFail();

    foreach (['ท่าเรือเกาะกูด', 'ท่าเรือเกาะหมาก'] as $islandPort) {
        $route = Route::where('destination_port_id', $sok->id)->whereHas('origin', fn ($q) => $q->where('name', $islandPort))->firstOrFail();
        $trip = Trip::where('route_id', $route->id)->orderBy('departs_at')->firstOrFail();

        $this->get('/book?origin='.$route->origin_port_id.'&dest='.$route->destination_port_id.'&date='.$trip->departs_at->toDateString().'&pax=2')
            ->assertRedirect(); // ส่งต่อไป /reserve (ส่วนล่างยังตรวจโค้ดหน้าเดิมที่เก็บไว้)

        Livewire\Livewire::test(App\Livewire\BookingFlow::class, [
            'origin' => $route->origin_port_id, 'dest' => $route->destination_port_id, 'date' => $trip->departs_at->toDateString(), 'pax' => 2,
        ])->call('chooseOutbound', $trip->id)
            ->set('contactName', 'ลูกค้าออกจากเกาะ')->set('contactPhone', '081-111-2222')->set('contactEmail', 'island@example.test')
            ->call('submit')->assertRedirect();

        $b = Booking::where('contact_name', 'ลูกค้าออกจากเกาะ')->latest('id')->firstOrFail();
        expect($b->reference)->toMatch('/^BK\d{6}\d{4,}$/')->and($b->total_amount)->toBe(1200)->and($trip->fresh()->seats_taken)->toBe(2);
        $b->delete();
    }
});

it('ราคาเด็ก 400 ต่อคนต่อขาบนเส้นทางเดโม (ผู้ใหญ่ 600) ผ่าน service', function () {
    app(DemoCatalog::class)->install($this->from, 10);
    $trip = sokKoodTrip('2026-12-08', '08:30');

    $b = app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 3, 'child_ages' => [6, 9], 'contact_name' => 'ครอบครัว',
        'contact_phone' => '0812345678', 'contact_email' => 'f@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);

    expect($b->total_amount)->toBe(600 + 400 * 2)->and($b->reference)->toStartWith('BK');
});

it('แก้จุดขึ้นเรือเดิมที่บอกว่ากลับตราด แต่ไม่ทับข้อความที่ผู้ดูแลแก้เอง', function () {
    Port::where('name', 'ท่าเรือเกาะหมาก')->update(['boarding_point' => 'หน้าร้านกาแฟ']);

    app(DemoCatalog::class)->install($this->from, 5);

    expect(Port::where('name', 'ท่าเรือเกาะกูด')->value('boarding_point'))->toBe('จุดขึ้นเรือกลับแหลมศอก')
        ->and(Port::where('name', 'ท่าเรือเกาะหมาก')->value('boarding_point'))->toBe('หน้าร้านกาแฟ');
});
