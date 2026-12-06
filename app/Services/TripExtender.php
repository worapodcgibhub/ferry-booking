<?php

namespace App\Services;

use App\Models\Route;
use App\Models\Trip;
use Carbon\CarbonInterface;

/**
 * เติมเที่ยวล่วงหน้าให้เส้นทางที่เปิดอยู่: ใช้เวลา ราคา และที่นั่งของ "วันสุดท้ายที่มีเที่ยว" เป็นแบบ
 * สร้างเฉพาะเที่ยวที่ยังไม่มี (เส้นทาง + เวลาออกเดียวกัน) ไม่แก้ราคา ที่นั่ง seats_taken หรือสถานะของเที่ยวเดิม
 */
class TripExtender
{
    public function __construct(private TripGenerator $generator) {}

    /** @return int จำนวนเที่ยวที่สร้างใหม่ */
    public function extend(CarbonInterface $today, int $days): int
    {
        $to = $today->copy()->addDays($days - 1)->startOfDay();
        $created = 0;
        foreach (Route::where('is_active', true)->get() as $route) {
            $last = Trip::where('route_id', $route->id)->max('departs_at');
            if (! $last) {
                continue; // ยังไม่เคยมีเที่ยว ไม่มีแบบให้ใช้ (สร้างครั้งแรกที่หน้า "รอบเรือ")
            }
            $day = \Illuminate\Support\Carbon::parse($last)->toDateString();
            $template = Trip::where('route_id', $route->id)->whereDate('departs_at', $day)->orderBy('departs_at')->get();
            $times = $template->map(fn (Trip $t) => $t->departs_at->format('H:i'))->all();
            $created += $this->generator->generate(
                $route, $today->copy()->startOfDay(), $to, $times, (int) $template->first()->price, (int) $template->first()->capacity,
                [], (string) $template->first()->provider,
            );
        }

        return $created;
    }
}
