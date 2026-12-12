<?php

namespace App\Support;

/** ผลคำนวณราคา: รายละเอียดต่อขา (คีย์ = ทิศทาง เช่น outbound/return) ยอดรวม และการจัดผู้โดยสารที่ใช้คิด */
final class PriceQuote
{
    /** @param  array<string, LegPrice>  $legs */
    public function __construct(
        public readonly array $legs,
        public readonly int $total,
        public readonly ?PassengerPlan $plan = null,
    ) {}
}
