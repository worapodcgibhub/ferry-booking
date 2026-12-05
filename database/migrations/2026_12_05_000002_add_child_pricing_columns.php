<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ราคาเด็กและการแช่แข็งราคาตามอายุ: เพิ่มเฉพาะคอลัมน์ใหม่แบบ nullable ไม่แก้หรือลบคอลัมน์เดิม
 * - routes.child_price: ราคาเด็กต่อคนต่อเที่ยว (null = ราคาเดียวกับผู้ใหญ่ คือ trips.price ของรอบ)
 * - booking_legs: จำนวนที่คิดเงินและราคาเด็กต่อหัว ณ ตอนจอง (unit_price เดิม = ราคาผู้ใหญ่ต่อหัว)
 *   ขาของการจองเก่าได้ null ทั้งหมด และไม่ถูกคำนวณใหม่
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            $table->unsignedInteger('child_price')->nullable()->after('duration_minutes');
        });

        Schema::table('booking_legs', function (Blueprint $table) {
            $table->unsignedSmallInteger('adults')->nullable()->after('unit_price');          // จำนวนที่จ่ายราคาผู้ใหญ่ (unit_price)
            $table->unsignedSmallInteger('children_paid')->nullable()->after('adults');       // จำนวนที่จ่ายราคาเด็ก
            $table->unsignedInteger('child_unit_price')->nullable()->after('children_paid');  // ราคาเด็กต่อหัว ณ ตอนจอง
            $table->unsignedSmallInteger('children_free')->nullable()->after('child_unit_price'); // เด็กเล็กฟรี (ใช้ที่นั่ง)
        });
    }

    public function down(): void
    {
        Schema::table('booking_legs', function (Blueprint $table) {
            $table->dropColumn(['adults', 'children_paid', 'child_unit_price', 'children_free']);
        });

        Schema::table('routes', function (Blueprint $table) {
            $table->dropColumn('child_price');
        });
    }
};
