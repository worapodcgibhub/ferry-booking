<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * เลขจอง BK + yymmdd (วันที่สร้าง เวลาไทย) + ลำดับต่อวันอย่างน้อย 4 หลัก เช่น BK2612050001
 * เกิน 9999 ในวันเดียวลำดับยาวขึ้นเป็น 5 หลักเอง (BK26120510000)
 *
 * ลำดับเพิ่มด้วยคำสั่ง UPDATE ... SET last_number = last_number + 1 ซึ่งล็อกแถวของวันนั้นไว้จน commit
 * คำขอที่มาพร้อมกันจึงต่อคิวกันที่แถวนี้ ไม่มีการอ่านเลขล่าสุดแล้วบวกหนึ่ง
 * ควรเรียกภายในธุรกรรมของการสร้างการจอง: ถ้าการจองล้มเหลว ลำดับถูกย้อนคืนด้วย
 */
class BookingReference
{
    private const TABLE = 'booking_reference_counters';

    public const TIMEZONE = 'Asia/Bangkok';

    public function next(): string
    {
        $today = now(self::TIMEZONE);
        $day = $today->toDateString();

        $number = DB::transaction(function () use ($day) {
            DB::table(self::TABLE)->insertOrIgnore(['day' => $day, 'last_number' => 0]);
            DB::table(self::TABLE)->where('day', $day)->increment('last_number');

            return (int) DB::table(self::TABLE)->where('day', $day)->lockForUpdate()->value('last_number');
        });

        return 'BK'.$today->format('ymd').str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
