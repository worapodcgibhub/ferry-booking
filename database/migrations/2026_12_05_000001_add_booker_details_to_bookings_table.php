<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ข้อมูลผู้จองเพิ่มเติมจาก wizard ขั้นที่ 4: เพิ่มเฉพาะคอลัมน์ใหม่แบบ nullable/มี default
 * ไม่แก้หรือลบคอลัมน์เดิม การจองเดิมจึงได้ค่าว่าง/ค่าเริ่มต้น
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('emergency_phone', 30)->nullable()->after('contact_email'); // เบอร์ฉุกเฉิน (normalize แล้ว)
            $table->string('arrival_by', 20)->nullable()->after('emergency_phone');    // car | plane | tour_bus
            $table->boolean('has_pet')->default(false)->after('arrival_by');           // ชำระเพิ่มหน้าเคาน์เตอร์
            $table->string('dropoff_place')->nullable()->after('has_pet');            // ที่พักให้รถไปส่ง
            $table->string('pickup_place')->nullable()->after('dropoff_place');       // ที่พักให้ไปรับกลับ
            $table->json('child_ages')->nullable()->after('passengers');              // อายุเด็กรายคน (ปี)
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['emergency_phone', 'arrival_by', 'has_pet', 'dropoff_place', 'pickup_place', 'child_ages']);
        });
    }
};
