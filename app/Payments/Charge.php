<?php

namespace App\Payments;

use Carbon\CarbonImmutable;

/** ข้อมูล charge ที่เราสนใจจาก Omise (ไม่เก็บ payload ดิบ) */
final class Charge
{
    public function __construct(
        public readonly string $id,
        public readonly string $status,          // pending | successful | failed | expired | reversed ...
        public readonly bool $paid,
        public readonly int $amount,             // สตางค์
        public readonly string $currency,        // THB
        public readonly array $metadata = [],
        public readonly ?string $authorizeUri = null,
        public readonly ?string $qrDownloadUri = null,
        public readonly ?CarbonImmutable $expiresAt = null,
        public readonly ?string $failureCode = null,
    ) {}

    public function isSuccessful(): bool
    {
        return $this->status === 'successful' && $this->paid;
    }

    /** สถานะสิ้นสุดที่ไม่มีทางสำเร็จแล้ว */
    public function isDead(): bool
    {
        return in_array($this->status, ['failed', 'expired', 'reversed'], true);
    }
}
