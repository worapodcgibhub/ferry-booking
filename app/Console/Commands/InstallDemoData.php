<?php

namespace App\Console\Commands;

use App\Services\DemoCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class InstallDemoData extends Command
{
    protected $signature = 'ferry:demo-data {--from=2026-12-08 : วันแรกที่สร้างเที่ยว (Y-m-d)} {--days=60}';

    protected $description = 'ใส่ข้อมูลเดโม (ท่าแหลมศอก เกาะกูด/หมาก ตารางเวลา ราคา 600/400) รันซ้ำได้ ไม่ลบข้อมูล';

    public function handle(DemoCatalog $catalog): int
    {
        try {
            $from = Carbon::createFromFormat('!Y-m-d', (string) $this->option('from'));
        } catch (\Throwable) {
            $from = null;
        }
        $days = (int) $this->option('days');
        if (! $from || $days < 1 || $days > 365) {
            $this->error('--from ต้องเป็น Y-m-d และ --days 1–365');

            return self::FAILURE;
        }
        $r = $catalog->install($from, $days);
        $this->info("สร้างเที่ยวใหม่ {$r['trips_created']} · ตั้งที่นั่งสถานการณ์ {$r['scenarios']} เที่ยว · ปิดการขายเที่ยวเก่า {$r['closed_trips']} เที่ยว");

        return self::SUCCESS;
    }
}
