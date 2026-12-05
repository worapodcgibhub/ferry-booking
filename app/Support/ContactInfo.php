<?php

namespace App\Support;

/** ช่องทางรับโอน/ติดต่อที่ลูกค้าเห็น อ่านจาก config/ferry.php (ค่าจาก .env) ตั้งค่าไม่ครบ = null เพื่อให้หน้าจอซ่อนกล่อง */
final class ContactInfo
{
    /** @return array{name: string, account_name: string, account_no: string}|null ต้องครบทั้งสามค่า */
    public static function bank(): ?array
    {
        $bank = [];
        foreach (['name', 'account_name', 'account_no'] as $key) {
            $bank[$key] = trim((string) config("ferry.bank.{$key}"));
            if ($bank[$key] === '') {
                return null;
            }
        }

        return $bank;
    }

    /** ลิงก์ LINE ที่ใช้ได้ต้องเป็น https:// เท่านั้น */
    public static function lineUrl(): ?string
    {
        $url = trim((string) config('ferry.line_url'));

        return str_starts_with($url, 'https://') ? $url : null;
    }
}
