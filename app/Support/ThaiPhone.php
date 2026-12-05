<?php

namespace App\Support;

use App\Models\Booking;

/** เบอร์โทรไทย: ตรวจรูปแบบและเก็บแบบ normalize (ตัวเลขล้วน ขึ้นต้นด้วย 0) */
final class ThaiPhone
{
    /** ตัวเลขล้วน และแปลง +66 / 66 นำหน้าเป็น 0 (กฎเดียวกับการค้นหาการจอง) */
    public static function normalize(?string $phone): string
    {
        return Booking::normalizePhone($phone);
    }

    /** มือถือ 06/08/09 + 8 หลัก หรือเบอร์บ้าน 02–07 + 7 หลัก; อนุญาตเฉพาะตัวเลข ช่องว่าง - . ( ) และ + นำหน้า */
    public static function isValid(?string $phone): bool
    {
        $phone = trim((string) $phone);
        if (! preg_match('/^\+?[0-9\s\-.()]+$/', $phone)) {
            return false;
        }

        return (bool) preg_match('/^(0[689]\d{8}|0[2-7]\d{7})$/', self::normalize($phone));
    }
}
