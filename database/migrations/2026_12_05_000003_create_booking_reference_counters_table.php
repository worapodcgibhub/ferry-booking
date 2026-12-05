<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ตัวนับลำดับเลขจองรายวัน (วันที่ตามเวลาไทย) ใช้สร้างเลข BKyymmddNNNN แบบ atomic
 * ตารางใหม่เท่านั้น ไม่แตะ bookings (unique index ของ bookings.reference มีอยู่แล้ว)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_reference_counters', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_reference_counters');
    }
};
