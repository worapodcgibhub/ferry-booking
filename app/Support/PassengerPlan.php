<?php

namespace App\Support;

/**
 * ผลการจัดผู้โดยสารตามกฎอายุและกฎเด็กเล็ก (สร้างโดย PriceCalculator::plan เท่านั้น)
 * ใช้ทั้งนับที่นั่งที่ต้องกันและนับเงิน: จ่ายราคาผู้ใหญ่ = adults, จ่ายราคาเด็ก = childrenPaid(), ฟรีนั่งตัก = lap
 */
final class PassengerPlan
{
    /** เด็กเล็กฟรี นั่งกับผู้ปกครอง ไม่ใช้ที่นั่ง */
    public const LAP = 'lap';

    /** เด็กเล็กที่ลูกค้าติ๊กซื้อที่นั่ง (ราคาเด็ก) */
    public const BOUGHT = 'bought';

    /**
     * (เลิกใช้ตั้งแต่ C5) เดิม = เด็กเล็กที่เกินจำนวนผู้ใหญ่ ระบบซื้อที่นั่งให้ plan() ไม่สร้างสถานะนี้แล้ว
     * เก็บชื่อไว้อ่าน child_seats ของการจองเก่าเท่านั้น (Booking::childSeatCounts นับเป็นซื้อที่นั่ง)
     */
    public const LEGACY_AUTO = 'auto';

    /** อายุถึงเกณฑ์เก็บเงินแต่ไม่เกิน child_max_age (ราคาเด็ก) */
    public const CHILD = 'child';

    /** แจ้งเป็นเด็กแต่อายุเกิน child_max_age (ราคาผู้ใหญ่ นับเป็นผู้ใหญ่ ดูแลเด็กเล็กได้) */
    public const ADULT = 'adult';

    /**
     * @param  int  $adults  ผู้จ่ายราคาผู้ใหญ่ทั้งหมด (ผู้ใหญ่ที่แจ้ง + เด็กที่อายุเกิน child_max_age)
     * @param  list<string>  $childStatuses  สถานะเด็กรายคน ตามลำดับ child_ages
     * @param  int  $startAge  อายุเริ่มเก็บเงินที่ใช้คำนวณ (เก็บเป็น snapshot ตอนจอง)
     */
    public function __construct(
        public readonly int $adults,
        public readonly array $childStatuses,
        public readonly int $startAge,
    ) {}

    public function count(string $status): int
    {
        return count(array_keys($this->childStatuses, $status, true));
    }

    /** เด็กเล็กนั่งตัก (ฟรี ไม่ใช้ที่นั่ง) */
    public function lap(): int
    {
        return $this->count(self::LAP);
    }

    /** จ่ายราคาเด็ก = เด็กตามอายุ + เด็กเล็กที่ลูกค้าติ๊กซื้อที่นั่ง */
    public function childrenPaid(): int
    {
        return $this->count(self::CHILD) + $this->count(self::BOUGHT);
    }

    /** ที่นั่งที่ต้องกัน = ผู้ใหญ่ + ผู้จ่ายราคาเด็ก (เด็กเล็กนั่งตักไม่ใช้ที่นั่ง) */
    public function seats(): int
    {
        return $this->adults + $this->childrenPaid();
    }

    /** คนบนเรือทั้งหมด (นับคน/เสื้อชูชีพ) */
    public function headcount(): int
    {
        return $this->seats() + $this->lap();
    }
}
