<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ค่าตั้งค่าที่เจ้าของระบบแก้ได้จากหลังบ้าน (key/value) ไม่ใส่แถวเริ่มต้น:
 * ไม่มีแถว = ใช้ค่า fallback ในโค้ด (ดู App\Support\FerrySettings) เว็บจึงใช้ได้ทันทีโดยไม่ต้องรัน seeder
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
