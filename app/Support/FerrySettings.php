<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * ค่าตั้งค่าที่เจ้าของระบบแก้จากหลังบ้าน (ตาราง settings) พร้อม cache และค่า fallback ในโค้ด
 * ไม่มีแถว / ตารางยังไม่ถูกสร้าง (host ที่ยังไม่ migrate) / อ่านไม่ได้ → ใช้ fallback เว็บไม่ล่ม
 */
final class FerrySettings
{
    public const CHILD_CHARGE_START_AGE = 'child_charge_start_age';

    private const CACHE_PREFIX = 'ferry:setting:';

    /**
     * "อายุเริ่มเก็บเงิน" (ปี): เด็กอายุต่ำกว่านี้ฟรี นั่งกับผู้ปกครอง ตั้งแต่อายุนี้ถึง child_max_age จ่ายราคาเด็ก
     * ช่วง 0..child_max_age+1 (0 = ไม่มีเด็กฟรี, child_max_age+1 = เด็กทุกอายุฟรี ไม่มีช่วงราคาเด็ก)
     * fallback = child_free_max_age (env FERRY_CHILD_FREE_MAX_AGE เดิม ค่าเริ่มต้น 4) + 1 = 5
     */
    public static function childChargeStartAge(): int
    {
        $max = self::maxChildChargeStartAge();
        $stored = self::stored(self::CHILD_CHARGE_START_AGE);
        if ($stored !== null && ctype_digit($stored) && (int) $stored <= $max) {
            return (int) $stored;
        }

        return min($max, (int) config('ferry.child_free_max_age') + 1);
    }

    /** ค่าสูงสุดที่ตั้งได้ = child_max_age + 1 (12 ตามค่าเริ่มต้น) */
    public static function maxChildChargeStartAge(): int
    {
        return (int) config('ferry.child_max_age') + 1;
    }

    /** บันทึกค่าใหม่ (ผู้เรียกตรวจสิทธิ์และรูปแบบแล้ว) ค่านอกช่วงโยน InvalidArgumentException */
    public static function setChildChargeStartAge(int $age): void
    {
        if ($age < 0 || $age > self::maxChildChargeStartAge()) {
            throw new \InvalidArgumentException('อายุเริ่มเก็บเงินต้องอยู่ระหว่าง 0 ถึง '.self::maxChildChargeStartAge().' ปี');
        }
        Setting::updateOrCreate(['key' => self::CHILD_CHARGE_START_AGE], ['value' => (string) $age]);
        Cache::forget(self::CACHE_PREFIX.self::CHILD_CHARGE_START_AGE);
    }

    /** ค่าดิบจากตาราง (cache รวมกรณี "ไม่มีแถว") อ่านไม่ได้คืน null และไม่ cache ความล้มเหลว */
    private static function stored(string $key): ?string
    {
        try {
            return Cache::rememberForever(self::CACHE_PREFIX.$key, fn () => [
                'value' => Setting::where('key', $key)->value('value'),
            ])['value'];
        } catch (\Throwable) {
            return null;
        }
    }
}
