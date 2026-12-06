<?php

namespace App\Payments;

/**
 * ช่องทางชำระเงินออนไลน์ที่รองรับ kind: qr = แสดง QR บนหน้าเรา, redirect = ส่งลูกค้าไป authorize_uri แล้วกลับ return_uri
 * expires = Omise รับ expires_at ของช่องทางนี้ (ตามเอกสาร charges-api) ช่องทางที่ไม่รับ ห้ามส่งพารามิเตอร์นี้
 */
final class Methods
{
    public const ALL = [
        'mobile_banking_scb' => ['label' => 'แอป SCB Easy', 'kind' => 'redirect', 'expires' => false],
        // ชื่อ type ยืนยันจากหน้าเอกสาร Omise แต่ละธนาคาร (KTB รับ expires_at แค่ 60 วินาที–30 นาทีจึงไม่ส่ง ใช้ค่าเริ่มต้นของ Omise)
        'mobile_banking_kbank' => ['label' => 'แอป K PLUS (กสิกรไทย)', 'kind' => 'redirect', 'expires' => false],
        'mobile_banking_bay' => ['label' => 'แอป KMA (กรุงศรี)', 'kind' => 'redirect', 'expires' => false],
        'mobile_banking_bbl' => ['label' => 'แอป Bualuang mBanking (กรุงเทพ)', 'kind' => 'redirect', 'expires' => false],
        'mobile_banking_ktb' => ['label' => 'แอป KTB NEXT (กรุงไทย)', 'kind' => 'redirect', 'expires' => false],
        'promptpay' => ['label' => 'PromptPay QR', 'kind' => 'qr', 'expires' => true],
    ];

    public static function has(string $method): bool
    {
        return isset(self::ALL[$method]);
    }

    public static function label(string $method): string
    {
        return self::ALL[$method]['label'] ?? $method;
    }

    public static function kind(string $method): string
    {
        return self::ALL[$method]['kind'];
    }

    public static function supportsExpiry(string $method): bool
    {
        return self::ALL[$method]['expires'] ?? false;
    }

    /** @return array<string,array> */
    public static function enabled(): array
    {
        return OmiseConfig::configured() ? self::ALL : [];
    }
}
