<?php

namespace App\Console\Commands;

use App\Services\TripExtender;
use Illuminate\Console\Command;

class ExtendTrips extends Command
{
    protected $signature = 'ferry:extend-trips {--days=60 : เติมเที่ยวล่วงหน้ากี่วันนับจากวันนี้}';

    protected $description = 'เติมเที่ยวล่วงหน้าให้เส้นทางที่เปิดอยู่ (สร้างเฉพาะเที่ยวใหม่ ไม่แก้เที่ยวเดิม)';

    public function handle(TripExtender $extender): int
    {
        $days = (int) $this->option('days');
        if ($days < 1 || $days > 365) {
            $this->error('--days ต้องอยู่ระหว่าง 1 ถึง 365');

            return self::FAILURE;
        }
        $this->info('สร้างเที่ยวใหม่ '.$extender->extend(now(), $days).' เที่ยว');

        return self::SUCCESS;
    }
}
