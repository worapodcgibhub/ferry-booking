<?php

namespace App\Services;

use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * ตัวเลือกของ wizard จองเรือ (อ่านอย่างเดียว) คำนวณจากเส้นทางจริงในฐานข้อมูลเท่านั้น
 * ขาไป = ท่าบนฝั่ง (ports.island_id เป็น null) → ท่าบนเกาะ; ขากลับ = ท่าบนเกาะ → ท่าบนฝั่ง
 * นับเฉพาะเส้นทาง ท่า และเกาะที่เปิดใช้งาน
 */
class WizardOptions
{
    /** ท่าบนฝั่งที่มีเส้นทางเปิดใช้ไปเกาะ */
    public function originPorts(): Collection
    {
        $ids = $this->outboundRoutes()->pluck('origin_port_id');

        return Port::whereIn('id', $ids)->orderBy('id')->get();
    }

    /** เกาะที่ไปได้จากท่าบนฝั่งที่เลือก */
    public function islandsFrom(?int $portId): Collection
    {
        if (! $portId) {
            return collect();
        }
        $islandIds = $this->outboundRoutes()->where('origin_port_id', $portId)
            ->with('destination')->get()->pluck('destination.island_id');

        return $this->islands($islandIds);
    }

    /** เกาะที่มีเส้นทางเปิดใช้กลับเข้าฝั่ง */
    public function returnIslands(): Collection
    {
        return $this->islands($this->returnRoutes()->with('origin')->get()->pluck('origin.island_id'));
    }

    /** ท่าบนฝั่งที่มีเส้นทางจากเกาะที่เลือก */
    public function portsFromIsland(?int $islandId): Collection
    {
        if (! $islandId) {
            return collect();
        }
        $ids = $this->returnRoutes()->whereHas('origin', fn (Builder $q) => $q->where('island_id', $islandId))
            ->pluck('destination_port_id');

        return Port::whereIn('id', $ids)->orderBy('id')->get();
    }

    /** เส้นทางขาไปของคู่ท่าต้นทาง → ท่าปลายทาง เฉพาะเมื่อ wizard เลือกเส้นทางนี้ได้จริง (เลือกด้วยท่าบนฝั่ง + เกาะ) */
    public function offeredOutbound(int $originPortId, int $destinationPortId): ?Route
    {
        $route = $this->outboundRoute($originPortId, Port::find($destinationPortId)?->island_id);

        return $route?->destination_port_id === $destinationPortId ? $route : null;
    }

    /** เหมือน offeredOutbound แต่สำหรับขาแรกที่ออกจากเกาะ (ท่าบนเกาะ → ท่าบนฝั่ง) */
    public function offeredFromIsland(int $originPortId, int $destinationPortId): ?Route
    {
        $route = $this->returnRoute(Port::find($originPortId)?->island_id, $destinationPortId);

        return $route?->origin_port_id === $originPortId ? $route : null;
    }

    /** เส้นทางขาไปของคู่ ท่าบนฝั่ง → เกาะ (ถ้ามีหลายเส้นทาง ใช้ id ต่ำสุด) */
    public function outboundRoute(?int $portId, ?int $islandId): ?Route
    {
        if (! $portId || ! $islandId) {
            return null;
        }

        return $this->outboundRoutes()->where('origin_port_id', $portId)
            ->whereHas('destination', fn (Builder $q) => $q->where('island_id', $islandId))
            ->with(['origin', 'destination'])->orderBy('id')->first();
    }

    /** เส้นทางขากลับของคู่ เกาะ → ท่าบนฝั่ง (ถ้ามีหลายเส้นทาง ใช้ id ต่ำสุด) */
    public function returnRoute(?int $islandId, ?int $portId): ?Route
    {
        if (! $portId || ! $islandId) {
            return null;
        }

        return $this->returnRoutes()->where('destination_port_id', $portId)
            ->whereHas('origin', fn (Builder $q) => $q->where('island_id', $islandId))
            ->with(['origin', 'destination'])->orderBy('id')->first();
    }

    /** รอบเรือที่เปิดขายของเส้นทางในวันที่ระบุ (Y-m-d ตามเวลาไทย) เรียงตามเวลาออก */
    public function tripsOn(Route $route, string $date): Collection
    {
        return Trip::where('route_id', $route->id)->where('status', 'open')
            ->whereDate('departs_at', $date)->orderBy('departs_at')->get();
    }

    private function outboundRoutes(): Builder
    {
        return $this->activeRoutes()
            ->whereHas('origin', fn (Builder $q) => $q->whereNull('island_id'))
            ->whereHas('destination', fn (Builder $q) => $q->whereNotNull('island_id')->whereHas('island', fn (Builder $i) => $i->where('is_active', true)));
    }

    private function returnRoutes(): Builder
    {
        return $this->activeRoutes()
            ->whereHas('origin', fn (Builder $q) => $q->whereNotNull('island_id')->whereHas('island', fn (Builder $i) => $i->where('is_active', true)))
            ->whereHas('destination', fn (Builder $q) => $q->whereNull('island_id'));
    }

    private function activeRoutes(): Builder
    {
        return Route::query()->where('is_active', true)
            ->whereHas('origin', fn (Builder $q) => $q->where('is_active', true))
            ->whereHas('destination', fn (Builder $q) => $q->where('is_active', true));
    }

    private function islands(Collection $ids): Collection
    {
        return Island::whereIn('id', $ids->filter()->unique())->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')->get();
    }
}
