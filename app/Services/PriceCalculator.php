<?php

namespace App\Services;

use App\Models\Trip;
use App\Support\LegPrice;
use App\Support\PriceQuote;

/**
 * คิดราคาต่อคนต่อเที่ยวตามอายุ: ผู้ใหญ่ = ราคาของรอบ (trips.price), เด็ก = routes.child_price (null = ราคาผู้ใหญ่)
 * อายุ <= ferry.child_free_max_age ฟรี (ยังใช้ที่นั่ง), <= ferry.child_max_age ราคาเด็ก, มากกว่านั้นราคาผู้ใหญ่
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
     * จัดกลุ่มอายุเด็กตามกติกาเดียวกับการคิดราคา
     *
     * @param  list<int>  $childAges
     * @return array{0: int, 1: int, 2: int} [เด็กฟรี, เด็กจ่ายราคาเด็ก, อายุเกินเด็ก (นับเป็นผู้ใหญ่)]
     */
    public function classify(array $childAges): array
    {
        $freeMax = (int) config('ferry.child_free_max_age');
        $childMax = (int) config('ferry.child_max_age');

        $free = $paid = $older = 0;
        foreach ($childAges as $age) {
            match (true) {
                (int) $age <= $freeMax => $free++,
                (int) $age <= $childMax => $paid++,
                default => $older++,
            };
        }

        return [$free, $paid, $older];
    }
}
