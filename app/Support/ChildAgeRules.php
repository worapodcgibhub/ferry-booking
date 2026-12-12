<?php

namespace App\Support;

/**
 * อ่านกฎอายุเด็กจากค่า env อย่างปลอดภัย (ใช้ใน config/ferry.php)
 * อายุฟรีสูงสุดเป็นค่าเริ่มต้นของ "อายุเริ่มเก็บเงิน" (+1) ที่เจ้าของระบบแก้ได้ในหลังบ้าน (FerrySettings)
 * ค่าว่าง/ไม่ใช่จำนวนเต็ม >= 0 → ค่าเริ่มต้นของช่องนั้น ไม่ใช่ 0 (ซึ่งจะทำให้ไม่มีใครได้ราคาเด็ก)
 * ถ้าอายุฟรีมากกว่าอายุเด็ก ใช้ค่าเริ่มต้นทั้งคู่ แทนการโยน error ตอนบูต (ซึ่งจะทำให้ทั้งเว็บล่ม)
 */
final class ChildAgeRules
{
    public const DEFAULT_FREE_MAX_AGE = 4;

    public const DEFAULT_CHILD_MAX_AGE = 11;

    /** @return array{0: int, 1: int} [อายุสูงสุดที่ฟรี, อายุสูงสุดที่จ่ายราคาเด็ก] */
    public static function resolve(mixed $freeMax, mixed $childMax): array
    {
        $free = self::age($freeMax) ?? self::DEFAULT_FREE_MAX_AGE;
        $child = self::age($childMax) ?? self::DEFAULT_CHILD_MAX_AGE;

        return $free > $child ? [self::DEFAULT_FREE_MAX_AGE, self::DEFAULT_CHILD_MAX_AGE] : [$free, $child];
    }

    private static function age(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        if (is_string($value) && ctype_digit($value = trim($value))) {
            return (int) $value;
        }

        return null;
    }
}
