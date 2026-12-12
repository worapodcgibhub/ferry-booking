<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * กฎเด็กเล็ก (นั่งกับผู้ปกครอง ไม่ใช้ที่นั่ง): เพิ่มเฉพาะคอลัมน์ใหม่แบบ nullable ไม่แก้หรือลบคอลัมน์เดิม
 * - booking_legs.headcount: จำนวนคนบนเรือของขานั้น (รวมเด็กเล็กนั่งตัก ใช้นับคน/เสื้อชูชีพ)
 *   booking_legs.passengers ยังคงเป็น "จำนวนที่นั่งที่กันไว้" ซึ่งกลไกกัน/คืนที่นั่งใช้อยู่ (ไม่เปลี่ยนความหมาย)
 *   แถวเดิมทุกแถว: กฎเดิมเด็กทุกอายุใช้ที่นั่ง คน = ที่นั่ง จึงตั้ง headcount = passengers
 * - bookings.child_seats: สถานะเด็กรายคน ขนานกับ child_ages (lap|bought|auto|child|adult) ณ ตอนจอง
 * - bookings.child_charge_start_age: "อายุเริ่มเก็บเงิน" ณ ตอนจอง (snapshot)
 * การจองเดิมไม่ถูกคำนวณใหม่: ยอดเงินและที่นั่งที่กันไว้ไม่เปลี่ยน
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_legs', function (Blueprint $table) {
            $table->unsignedSmallInteger('headcount')->nullable()->after('passengers');
        });
        DB::table('booking_legs')->whereNull('headcount')->update(['headcount' => DB::raw('passengers')]);

        Schema::table('bookings', function (Blueprint $table) {
            $table->json('child_seats')->nullable()->after('child_ages');
            $table->unsignedTinyInteger('child_charge_start_age')->nullable()->after('child_seats');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['child_seats', 'child_charge_start_age']);
        });

        Schema::table('booking_legs', function (Blueprint $table) {
            $table->dropColumn('headcount');
        });
    }
};
