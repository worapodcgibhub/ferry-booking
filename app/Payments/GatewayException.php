<?php

namespace App\Payments;

use RuntimeException;

/** ข้อผิดพลาดจากช่องทางชำระเงิน ข้อความต้อง redact คีย์แล้วเสมอ ($public = ข้อความที่แสดงให้ลูกค้าได้) */
class GatewayException extends RuntimeException
{
    public function __construct(string $message, public readonly string $public = 'เชื่อมต่อระบบชำระเงินไม่ได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง', public readonly ?string $code_ = null, public readonly ?int $httpStatus = null)
    {
        parent::__construct(OmiseConfig::redact($message));
    }

    public function isNotFound(): bool
    {
        return $this->httpStatus === 404;
    }
}
