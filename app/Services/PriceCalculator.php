<?php

namespace App\Services;

use App\Models\Trip;
use App\Support\FerrySettings;
use App\Support\LegPrice;
use App\Support\PassengerPlan;
use App\Support\PriceQuote;

/**
 * คิดราคาต่อคนต่อเที่ยวตามอายุ: ผู้ใหญ่ = ราคาของรอบ (trips.price), เด็ก = routes.child_price (null = ราคาผู้ใหญ่)
 * อายุต่ำกว่า "อายุเริ่มเก็บเงิน" (FerrySettings, ค่าเริ่มต้น 5) ฟรี, ถึง ferry.child_max_age ราคาเด็ก, มากกว่านั้นราคาผู้ใหญ่
 * กฎเด็กเล็กนั่งตัก/ซื้อที่นั่ง/ซื้ออัตโนมัติและที่นั่งที่ต้องกัน: plan()
 * (ระยะ C1: quote() ยังคิดตาม classify() เหมือนเดิม การต่อ plan() เข้าการจองทำในระยะ C2)
 */
class PriceCalculator
{
    /**
     * @param  array<string, ?Trip>  $trips  รอบเรือของแต่ละขา เช่น ['outbound' => Trip, 'return' => ?Trip] (โหลด route ไว้แล้ว)
     * @param  list<int>  $childAges  อายุเด็กรายคน (ปี)
     */
    public function quote(array $trips, int $adults, array $childAges): PriceQuote
    {
        [$free, $paid, $older] = $this->classify($childAges);
        $adults += $older;

        $legs = [];
        foreach (array_filter($trips) as $direction => $trip) {
            $adultPrice = (int) $trip->price;
            $childPrice = (int) ($trip->route?->child_price ?? $adultPrice);
            $legs[$direction] = new LegPrice($direction, $adults, $adultPrice, $paid, $childPrice, $free,
                $adults * $adultPrice + $paid * $childPrice);
        }

        return new PriceQuote($legs, array_sum(array_map(fn (LegPrice $l) => $l->amount, $legs)));
    }

    /**
     * จัดกลุ่มอายุเด็กตามกติกาเดียวกับการคิดราคา (ตามอายุอย่างเดียว ไม่รวมการซื้อที่นั่งของเด็กเล็ก)
     *
     * @param  list<int>  $childAges
     * @return array{0: int, 1: int, 2: int} [เด็กเล็ก (อายุต่ำกว่าเกณฑ์เก็บเงิน), เด็กจ่ายราคาเด็ก, อายุเกินเด็ก (นับเป็นผู้ใหญ่)]
     */
    public function classify(array $childAges): array
    {
        $start = FerrySettings::childChargeStartAge();

        $free = $paid = $older = 0;
        foreach ($childAges as $age) {
            match ($this->category((int) $age, $start)) {
                PassengerPlan::LAP => $free++,
                PassengerPlan::CHILD => $paid++,
                default => $older++,
            };
        }

        return [$free, $paid, $older];
    }

    /**
     * สูตรกลางของกฎเด็กเล็ก: จัดสถานะเด็กรายคน แล้วได้ที่นั่งที่ต้องกันและจำนวนที่คิดเงิน
     * 1) อายุเกิน child_max_age → adult (ราคาผู้ใหญ่ ดูแลเด็กเล็กได้), อายุ >= อายุเริ่มเก็บเงิน → child (ราคาเด็ก)
     *    อายุต่ำกว่าเกณฑ์ → เด็กเล็ก
     * 2) เด็กเล็กที่อยู่ใน $boughtIdx (ลูกค้าติ๊กซื้อที่นั่ง) → bought (ราคาเด็ก ใช้ที่นั่ง)
     * 3) ผู้ใหญ่ 1 คนดูแลเด็กเล็กนั่งตักได้ 1 คน เด็กเล็กที่ยังไม่ติ๊กเกินจำนวนผู้ใหญ่ → auto (ราคาเด็ก ใช้ที่นั่ง)
     *    เลือกคนอายุมากก่อน อายุเท่ากันเลือกคนท้ายรายการก่อน (ราคาเท่ากันทุกคน ลำดับไม่กระทบยอด)
     * 4) ที่เหลือ → lap (ฟรี ไม่ใช้ที่นั่ง)
     *
     * @param  int  $adults  ผู้ใหญ่ที่แจ้ง (ไม่รวมเด็ก)
     * @param  list<int>  $childAges  อายุเด็กรายคน (ปี)
     * @param  list<int>  $boughtIdx  ลำดับ (เริ่ม 0) ของเด็กเล็กที่ลูกค้าติ๊กซื้อที่นั่ง
     *
     * @throws \InvalidArgumentException $boughtIdx ไม่ใช่จำนวนเต็ม ซ้ำ เกินจำนวนเด็ก หรือชี้เด็กที่อายุถึงเกณฑ์เก็บเงินแล้ว
     */
    public function plan(int $adults, array $childAges, array $boughtIdx = []): PassengerPlan
    {
        $start = FerrySettings::childChargeStartAge();
        $ages = array_map('intval', array_values($childAges));
        $statuses = array_map(fn (int $age) => $this->category($age, $start), $ages);

        if (count($boughtIdx) !== count(array_unique($boughtIdx, SORT_REGULAR))) {
            throw new \InvalidArgumentException('รายการเด็กที่ซื้อที่นั่งซ้ำกัน');
        }
        foreach ($boughtIdx as $i) {
            if (! is_int($i) || ($statuses[$i] ?? null) !== PassengerPlan::LAP) {
                throw new \InvalidArgumentException('ซื้อที่นั่งเพิ่มได้เฉพาะเด็กอายุต่ำกว่า '.$start.' ปี');
            }
            $statuses[$i] = PassengerPlan::BOUGHT;
        }

        $adultCount = $adults + count(array_keys($statuses, PassengerPlan::ADULT, true));
        $lap = array_keys($statuses, PassengerPlan::LAP, true);
        if (($excess = count($lap) - $adultCount) > 0) {
            usort($lap, fn (int $a, int $b) => [$ages[$b], $b] <=> [$ages[$a], $a]);
            foreach (array_slice($lap, 0, $excess) as $i) {
                $statuses[$i] = PassengerPlan::AUTO;
            }
        }

        return new PassengerPlan($adultCount, $statuses, $start);
    }

    /** หมวดตามอายุอย่างเดียว: adult | child | lap (เด็กเล็ก ก่อนพิจารณาการซื้อที่นั่ง) */
    private function category(int $age, int $start): string
    {
        return match (true) {
            $age > (int) config('ferry.child_max_age') => PassengerPlan::ADULT,
            $age >= $start => PassengerPlan::CHILD,
            default => PassengerPlan::LAP,
        };
    }
}
