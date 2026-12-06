<?php

namespace App\Payments;

/** อ่านค่า Omise จาก config('services.omise') (มาจาก .env) ไม่พิมพ์/คืนคีย์ออกไปนอกคลาสนี้ ยกเว้น OmiseGateway ที่ใช้ยืนยันตัวตน */
final class OmiseConfig
{
    public static function configured(): bool
    {
        return self::secretKey() !== '';
    }

    public static function secretKey(): string
    {
        return trim((string) config('services.omise.secret_key'));
    }

    public static function publicKey(): string
    {
        return trim((string) config('services.omise.public_key'));
    }

    /** คีย์โหมดทดสอบขึ้นต้น skey_test_ → แสดงป้าย "โหมดทดสอบ" */
    public static function isTestMode(): bool
    {
        return str_starts_with(self::secretKey(), 'skey_test_');
    }

    public static function webhookSecret(): string
    {
        return trim((string) config('services.omise.webhook_secret'));
    }

    /** ลบค่าคีย์ออกจากข้อความใดๆ ก่อนลง log/แสดงผล */
    public static function redact(string $text): string
    {
        foreach ([self::secretKey(), self::publicKey(), self::webhookSecret()] as $secret) {
            if ($secret !== '') {
                $text = str_replace($secret, '[redacted]', $text);
            }
        }

        return preg_replace('/\b[sp]key_(?:test_)?[0-9a-z]{8,}\b/i', '[redacted]', $text) ?? $text;
    }
}
