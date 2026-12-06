<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * ข้อมูลเดโมสำหรับลูกค้า (ตารางเวลา/ราคา/ที่นั่งเป็นข้อมูลสมมุติ) รันซ้ำได้ ไม่ลบอะไร
 * - สร้างเฉพาะที่ยังไม่มี (ไม่เขียนทับสิ่งที่ผู้ดูแลแก้แล้ว)
 * - เกาะ/ท่า/เส้นทางนอกชุดเดโมถูกตั้งเป็น inactive (ไม่ลบ) การจองเดิมยังเปิดดูได้
 * - เที่ยวที่ยังไม่มีอยู่เท่านั้นที่ถูกสร้าง ไม่แตะราคา/ที่นั่งของเที่ยวที่มีอยู่
 */
class DemoCatalog
{
    public const ADULT_PRICE = 600;

    public const CHILD_PRICE = 400;

    private const LEGACY_BOARDING = ['จุดขึ้นเรือกลับตราด', 'จุดขึ้นเรือกลับแหลมงอบ'];

    public const MAINLAND_PORT = 'ท่าเรือแหลมศอก';

    /** slug เกาะ => [ชื่อ, หัวข้อ, ลำดับ, คำอธิบาย, ไฟล์ภาพปก, ชื่อท่าบนเกาะ, ที่อยู่ท่า, จุดขึ้นเรือกลับ, หมายเหตุท่า, นาทีเดินทาง, เวลาไป, เวลากลับ, ที่นั่ง] */
    private const ISLANDS = [
        'koh-kood' => [
            'name' => 'เกาะกูด', 'headline' => 'ไปเกาะกูด', 'sort' => 1, 'cover' => 'koh-kood.jpg',
            'description' => 'เกาะใหญ่อันดับสองของไทย ทะเลใส หาดขาว',
            'port' => 'ท่าเรือเกาะกูด', 'location' => 'เกาะกูด จ.ตราด', 'boarding' => 'จุดขึ้นเรือกลับแหลมศอก',
            'note' => 'ใกล้ที่พักและบริการรถรับส่ง', 'minutes' => 90,
            'out' => ['08:30', '11:00', '14:00'], 'back' => ['09:30', '12:30', '15:30'], 'capacity' => 40,
        ],
        'koh-mak' => [
            'name' => 'เกาะหมาก', 'headline' => 'ไปเกาะหมาก', 'sort' => 2, 'cover' => 'koh-mak.jpg',
            'description' => 'เกาะเงียบสงบ เหมาะพักผ่อนช้า ๆ',
            'port' => 'ท่าเรือเกาะหมาก', 'location' => 'เกาะหมาก จ.ตราด', 'boarding' => 'จุดขึ้นเรือกลับแหลมศอก',
            'note' => 'ใกล้ร้านอาหารและรถรับส่ง', 'minutes' => 60,
            'out' => ['09:00', '13:00'], 'back' => ['10:30', '14:30'], 'capacity' => 30,
        ],
    ];

    /** เที่ยวสาธิตที่นั่งไม่พอ: [วัน, เวลา, ที่นั่งที่เหลือ] บนเส้นทางแหลมศอก → เกาะกูด */
    public const SCENARIOS = [
        ['date' => '2026-12-09', 'time' => '11:00', 'left' => 2],
        ['date' => '2026-12-10', 'time' => '11:00', 'left' => 0],
    ];

    public function __construct(private TripGenerator $generator) {}

    /** @return array{trips_created:int, scenarios:int, closed_trips:int} */
    public function install(CarbonInterface $from, int $days): array
    {
        return DB::transaction(function () use ($from, $days) {
            $area = Area::firstOrCreate(['slug' => 'trat'], ['name' => 'ตราด']);
            $mainland = Port::firstOrCreate(['name' => self::MAINLAND_PORT], [
                'area_id' => $area->id, 'location' => 'อ.แหลมงอบ จ.ตราด', 'boarding_point' => 'จุดขึ้นเรือไปเกาะกูดและเกาะหมาก',
                'note' => 'มีที่จอดรถ ร้านค้า และห้องน้ำ', 'map_url' => 'https://maps.google.com/?q=Laem+Sok+pier',
            ]);

            $keepIslands = $keepPorts = [];
            $keepPorts[] = $mainland->id;
            $routes = [];
            foreach (self::ISLANDS as $slug => $d) {
                $island = Island::firstOrCreate(['slug' => $slug], [
                    'area_id' => $area->id, 'name' => $d['name'], 'headline' => $d['headline'], 'sort_order' => $d['sort'],
                    'cover_path' => $this->installCover($d['cover']), 'description' => $d['description'],
                ]);
                $port = Port::firstOrCreate(['name' => $d['port']], [
                    'area_id' => $area->id, 'island_id' => $island->id, 'location' => $d['location'],
                    'boarding_point' => $d['boarding'], 'note' => $d['note'], 'map_url' => 'https://maps.google.com/?q='.urlencode($d['port']),
                ]);
                // จุดขึ้นเรือเดิมของ seed เก่าบอกว่ากลับตราด/แหลมงอบ แก้เฉพาะข้อความเดิมนั้น ไม่ทับที่ผู้ดูแลแก้เอง
                if (in_array($port->boarding_point, self::LEGACY_BOARDING, true)) {
                    $port->update(['boarding_point' => $d['boarding']]);
                }
                foreach ([[$mainland, $port, $d['out']], [$port, $mainland, $d['back']]] as [$o, $t, $times]) {
                    $route = Route::firstOrCreate(
                        ['origin_port_id' => $o->id, 'destination_port_id' => $t->id],
                        ['island_id' => $island->id, 'duration_minutes' => $d['minutes'], 'child_price' => self::CHILD_PRICE],
                    );
                    $routes[] = [$route, $times, $d['capacity']];
                }
                $keepIslands[] = $island->id;
                $keepPorts[] = $port->id;
            }

            // เปิดชุดเดโมกลับมาใช้ (เผื่อเคยถูกปิด) และปิดที่เหลือ ไม่ลบ
            Island::whereIn('id', $keepIslands)->update(['is_active' => true]);
            Port::whereIn('id', $keepPorts)->update(['is_active' => true]);
            $keepRoutes = array_map(fn ($r) => $r[0]->id, $routes);
            Route::whereIn('id', $keepRoutes)->update(['is_active' => true]);
            Island::whereNotIn('id', $keepIslands)->update(['is_active' => false]);
            Port::whereNotIn('id', $keepPorts)->update(['is_active' => false]);
            Route::whereNotIn('id', $keepRoutes)->update(['is_active' => false]);

            // เที่ยวเก่าบนเส้นทางที่ปิด: ปิดการขายเฉพาะที่ยังไม่มีการจองผูก (ไม่ลบ)
            $closed = Trip::whereNotIn('route_id', $keepRoutes)->where('status', 'open')->where('seats_taken', 0)
                ->whereNotIn('id', DB::table('booking_legs')->select('trip_id'))->update(['status' => 'closed']);

            $to = $from->copy()->addDays($days - 1);
            $created = 0;
            foreach ($routes as [$route, $times, $capacity]) {
                $created += $this->generator->generate($route, $from, $to, $times, self::ADULT_PRICE, $capacity);
            }

            return ['trips_created' => $created, 'scenarios' => $this->scenarios($routes[0][0]), 'closed_trips' => $closed];
        });
    }

    /** ตั้งที่นั่งของเที่ยวสถานการณ์ เฉพาะเที่ยวที่ไม่มีการจองผูกอยู่ (จึงไม่ทับการจองจริง) */
    private function scenarios(Route $route): int
    {
        $n = 0;
        foreach (self::SCENARIOS as $s) {
            $trip = Trip::where('route_id', $route->id)->where('departs_at', $s['date'].' '.$s['time'].':00')->first();
            if (! $trip || DB::table('booking_legs')->where('trip_id', $trip->id)->exists()) {
                continue;
            }
            $trip->update(['seats_taken' => max(0, $trip->capacity - $s['left'])]);
            $n++;
        }

        return $n;
    }

    private function installCover(string $file): string
    {
        $target = 'covers/'.$file;
        $disk = Storage::disk('public');
        if (! $disk->exists($target)) {
            $disk->put($target, file_get_contents(database_path('seeders/demo-images/'.$file)));
        }

        return $target;
    }
}
