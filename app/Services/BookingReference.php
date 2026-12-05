<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * เลขจอง BK + yymmdd (วันที่สร้าง เวลาไทย) + ลำดับต่อวันอย่างน้อย 4 หลัก เช่น BK2612050001
 * เกิน 9999 ในวันเดียวลำดับยาวขึ้นเป็น 5 หลักเอง (BK26120510000)
 *
 * เพิ่มลำดับด้วยคำสั่งเขียนคำสั่งเดียว INSERT ... ON DUPLICATE KEY UPDATE last_number = last_number + 1
 * (SQLite: ON CONFLICT DO UPDATE) ซึ่งได้ exclusive lock ของแถววันนั้นตั้งแต่แรกและถือไว้จน commit
 * ไม่ใช้ INSERT IGNORE แล้ว UPDATE เพราะ INSERT IGNORE ที่ชนแถวเดิมถือ shared lock ไว้
 * แล้วหลายธุรกรรมรออัปเกรดเป็น exclusive พร้อมกัน = deadlock ใน InnoDB
 *
 * ต้องเรียกภายในธุรกรรมของการสร้างการจอง และควรเป็นคำสั่งแรกของธุรกรรม (ก่อนการอ่านแบบธรรมดาใด ๆ
 * ที่จะเปิด snapshot) ถ้าการจองล้มเหลว ลำดับถูกย้อนคืนด้วย
 */
class BookingReference
{
    private const TABLE = 'booking_reference_counters';

    public const TIMEZONE = 'Asia/Bangkok';

    public function next(): string
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('BookingReference::next() ต้องเรียกภายในธุรกรรมของการสร้างการจอง');
        }

        $today = now(self::TIMEZONE);
        $day = $today->toDateString();
        $prefix = 'BK'.$today->format('ymd');

        DB::table(self::TABLE)->upsert(['day' => $day, 'last_number' => 1], ['day'], ['last_number' => DB::raw('last_number + 1')]);
        // อ่านแบบ locking read (ไม่เปิด snapshot) แถวนี้ล็อกอยู่โดยธุรกรรมนี้แล้ว จึงเป็นค่าที่เพิ่งเขียน
        $number = (int) DB::table(self::TABLE)->where('day', $day)->lockForUpdate()->value('last_number');

        // ได้ 1 = แถวของวันเพิ่งถูกสร้าง ถ้าแถวเคยหายกลางวัน (rollback migration, ลบมือ) ให้ต่อจากเลข BK สูงสุดของวันนั้น
        // ปลอดภัยจากการแข่งกัน เพราะธุรกรรมอื่นที่จะออกเลขของวันนี้ต้องรอล็อกแถวตัวนับที่เราถืออยู่
        if ($number === 1 && ($highest = $this->highestIssued($prefix)) > 0) {
            $number = $highest + 1;
            DB::table(self::TABLE)->where('day', $day)->update(['last_number' => $number]);
        }

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    /** ลำดับสูงสุดของเลข BK ที่มีอยู่แล้วของวันนั้น เทียบเป็นตัวเลข (สตริง "10000" เรียงก่อน "9999") */
    private function highestIssued(string $prefix): int
    {
        return DB::table('bookings')->where('reference', 'like', $prefix.'%')->lockForUpdate()->pluck('reference')
            ->map(fn (string $ref) => substr($ref, strlen($prefix)))
            ->filter(fn (string $seq) => ctype_digit($seq))
            ->map(fn (string $seq) => (int) $seq)
            ->max() ?? 0;
    }
}
