<?php

use App\Services\BookingService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('bookings:expire', function () {
    $n = app(BookingService::class)->expireDue();
    $this->info("คืนที่นั่งจากรายการหมดเวลา {$n} รายการ");
})->purpose('คืนที่นั่งของรายการที่เลยเวลาแจ้งโอน');

Schedule::command('bookings:expire')->everyMinute();

// เติมเที่ยวล่วงหน้า 60 วันทุกชั่วโมง (ถูกมาก ไม่ทำอะไรถ้าครบแล้ว) (สร้างเฉพาะเที่ยวใหม่) ต้องมี cron เรียก `php artisan schedule:run` อย่างน้อยทุก 15 นาที
Schedule::command('ferry:extend-trips')->hourly();

// ชดเชย webhook ที่ไม่มา: ถาม Omise ซ้ำสำหรับการชำระเงินออนไลน์ที่ยังรอผล (ไม่ทำอะไรถ้าไม่มี)
Schedule::command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping(10);
