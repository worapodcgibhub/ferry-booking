<?php

namespace App\Console\Commands;

use App\Services\DemoBookings;
use Illuminate\Console\Command;

class DemoBookingsCommand extends Command
{
    protected $signature = 'ferry:demo-bookings
        {--remove : ลบเฉพาะการจองตัวอย่าง (ชื่อขึ้นต้น "ตัวอย่าง" อีเมล @example.invalid) แล้วนับที่นั่งใหม่}
        {--reset : ล้างการจองทั้งหมด (รวมที่ลูกค้าลองจอง) แล้วสร้างชุดตัวอย่างใหม่ ไม่แตะผู้ใช้/เส้นทาง/รอบเรือ}
        {--force : ข้ามการถามยืนยัน (ใช้ในสคริปต์)}';

    protected $description = 'สร้าง/ลบ/รีเซ็ตการจองตัวอย่างสำหรับเว็บเดโม (ผ่านตรรกะจองจริง ไม่ส่งอีเมล ไม่สร้างการชำระออนไลน์)';

    public function handle(DemoBookings $demo): int
    {
        if ($this->option('remove') && $this->option('reset')) {
            $this->error('ใช้ --remove กับ --reset พร้อมกันไม่ได้');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            $this->info('ลบการจองตัวอย่าง '.$demo->remove().' รายการ และนับที่นั่งใหม่แล้ว');

            return self::SUCCESS;
        }

        if ($this->option('reset')) {
            $this->warn('คำเตือน: --reset จะลบ "การจองทั้งหมด" ในฐานข้อมูลนี้ (รวมที่ลูกค้าจองจริง/ลองจอง สลิป และรายการชำระออนไลน์) แล้วสร้างชุดตัวอย่างใหม่');
            $this->warn('ไม่แตะผู้ใช้ เส้นทาง และรอบเรือ แต่ย้อนกลับไม่ได้ ฐานที่ใช้อยู่: '.\DB::connection()->getDatabaseName().' (APP_ENV='.app()->environment().')');
            if (! $this->option('force') && ! $this->confirm('ยืนยันล้างการจองทั้งหมด?', false)) {
                $this->line('ยกเลิก ไม่มีการเปลี่ยนแปลง');

                return self::FAILURE;
            }
            $this->info('ล้างการจองทั้งหมด '.$demo->wipeAllBookings().' รายการ');
        }

        try {
            $r = $demo->create();
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("สร้างการจองตัวอย่าง {$r['bookings']} รายการ · รอบ 9 ธ.ค. 11:00 เหลือ {$r['left_a']} ที่ · รอบ 10 ธ.ค. 11:00 เหลือ {$r['left_b']} ที่");

        return self::SUCCESS;
    }
}
