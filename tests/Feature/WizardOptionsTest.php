<?php

use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Services\WizardOptions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
    $this->opts = app(WizardOptions::class);
});

function portId(string $name): int
{
    return Port::where('name', $name)->value('id');
}

function islandId(string $slug): int
{
    return Island::where('slug', $slug)->value('id');
}

it('ต้นทางขาไปมีเฉพาะท่าบนฝั่งที่มีเส้นทางเปิดใช้ไปเกาะ', function () {
    expect($this->opts->originPorts()->pluck('name')->all())->toBe(['ท่าเรือตราด', 'ท่าเรือแหลมงอบ']);

    Route::where('origin_port_id', portId('ท่าเรือแหลมงอบ'))->update(['is_active' => false]);
    expect($this->opts->originPorts()->pluck('name')->all())->toBe(['ท่าเรือตราด']);
});

it('เกาะปลายทางขาไปมีเฉพาะเกาะที่มีเส้นทางจริงจากท่าที่เลือก', function () {
    expect($this->opts->islandsFrom(portId('ท่าเรือตราด'))->pluck('slug')->all())->toBe(['koh-kood'])
        ->and($this->opts->islandsFrom(portId('ท่าเรือแหลมงอบ'))->pluck('slug')->all())->toBe(['koh-mak'])
        ->and($this->opts->islandsFrom(null))->toBeEmpty();

    Island::where('slug', 'koh-kood')->update(['is_active' => false]);
    expect($this->opts->islandsFrom(portId('ท่าเรือตราด')))->toBeEmpty();
});

it('เกาะต้นทางขากลับและท่าปลายทางขากลับมาจากเส้นทางจริงที่เปิดใช้', function () {
    expect($this->opts->returnIslands()->pluck('slug')->all())->toBe(['koh-kood', 'koh-mak'])
        ->and($this->opts->portsFromIsland(islandId('koh-kood'))->pluck('name')->all())->toBe(['ท่าเรือตราด'])
        ->and($this->opts->portsFromIsland(islandId('koh-mak'))->pluck('name')->all())->toBe(['ท่าเรือแหลมงอบ']);

    Route::where('origin_port_id', portId('ท่าเรือเกาะหมาก'))->update(['is_active' => false]);
    expect($this->opts->returnIslands()->pluck('slug')->all())->toBe(['koh-kood'])
        ->and($this->opts->portsFromIsland(islandId('koh-mak')))->toBeEmpty();
});

it('หาเส้นทางจากคู่ท่า-เกาะ คืน null เมื่อไม่มีเส้นทางจริง', function () {
    $out = $this->opts->outboundRoute(portId('ท่าเรือตราด'), islandId('koh-kood'));
    $ret = $this->opts->returnRoute(islandId('koh-mak'), portId('ท่าเรือแหลมงอบ'));

    expect($out->origin->name)->toBe('ท่าเรือตราด')->and($out->destination->name)->toBe('ท่าเรือเกาะกูด')
        ->and($ret->origin->name)->toBe('ท่าเรือเกาะหมาก')->and($ret->destination->name)->toBe('ท่าเรือแหลมงอบ')
        ->and($this->opts->outboundRoute(portId('ท่าเรือตราด'), islandId('koh-mak')))->toBeNull()
        ->and($this->opts->returnRoute(islandId('koh-kood'), portId('ท่าเรือแหลมงอบ')))->toBeNull()
        ->and($this->opts->outboundRoute(null, null))->toBeNull();
});

it('รอบของวันดึงจากฐานข้อมูลตามเส้นทางและวัน เรียงตามเวลา ไม่รวมรอบที่ปิด', function () {
    $route = $this->opts->outboundRoute(portId('ท่าเรือตราด'), islandId('koh-kood'));

    expect($this->opts->tripsOn($route, '2026-12-06')->map(fn ($t) => $t->departs_at->format('H:i'))->all())
        ->toBe(['08:00', '11:00', '14:00']);

    Trip::create(['route_id' => $route->id, 'departs_at' => '2026-12-06 06:30', 'arrives_at' => '2026-12-06 07:40', 'price' => 450, 'capacity' => 40]);
    Trip::where('route_id', $route->id)->where('departs_at', '2026-12-06 14:00:00')->update(['status' => 'closed']);

    expect($this->opts->tripsOn($route, '2026-12-06')->map(fn ($t) => $t->departs_at->format('H:i'))->all())
        ->toBe(['06:30', '08:00', '11:00'])
        ->and($this->opts->tripsOn($route, '2027-06-01'))->toBeEmpty();
});
