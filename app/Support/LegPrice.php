<?php

namespace App\Support;

/** รายละเอียดราคาของขาเดียว: จำนวน × ราคาต่อหัว ของผู้ใหญ่ เด็กที่จ่าย และเด็กฟรี */
final class LegPrice
{
    public function __construct(
        public readonly string $direction,
        public readonly int $adults,
        public readonly int $adultPrice,
        public readonly int $childrenPaid,
        public readonly int $childPrice,
        public readonly int $childrenFree,
        public readonly int $amount,
    ) {}

    /** จำนวนที่นั่งของขานี้ = ผู้ใหญ่ + ผู้จ่ายราคาเด็ก (เด็กเล็กฟรีนั่งกับผู้ปกครอง ไม่ใช้ที่นั่ง ดู PassengerPlan) */
    public function seats(): int
    {
        return $this->adults + $this->childrenPaid;
    }
}
