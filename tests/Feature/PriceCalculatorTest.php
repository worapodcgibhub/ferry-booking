<?php

use App\Models\Route;
use App\Models\Trip;
use App\Services\PriceCalculator;

/*
 * ราคาต่อคนต่อเที่ยว: ผู้ใหญ่ = ราคาของรอบเรือ (trips.price), เด็ก = routes.child_price (null = ราคาผู้ใหญ่)
 * อายุ 0–4 ฟรี, 5–11 ราคาเด็ก, 12 ขึ้นไปราคาผู้ใหญ่ (ตาม config/ferry.php)
 * ราคาตัวอย่างเดโม ผู้ใหญ่ 600 เด็ก 400 ใช้ในเทสต์เท่านั้น ไม่ได้ seed
 */
function pcTrip(int $adult = 600, ?int $child = 400): Trip
{
    return (new Trip(['price' => $adult]))->setRelation('route', new Route(['child_price' => $child]));
}

function pcQuote(array $legs, int $adults, array $ages)
{
    return app(PriceCalculator::class)->quote($legs, $adults, $ages);
}

it('ไป-กลับ ผู้ใหญ่ 2 + เด็กอายุ 5–11 หนึ่งคน = (2×600 + 1×400) × 2 ขา = 3,200', function () {
    $q = pcQuote(['outbound' => pcTrip(), 'return' => pcTrip()], 2, [8]);

    expect($q->total)->toBe(3200)->and($q->legs)->toHaveCount(2);
    foreach (['outbound', 'return'] as $dir) {
        $leg = $q->legs[$dir];
        expect([$leg->adults, $leg->adultPrice, $leg->childrenPaid, $leg->childPrice, $leg->childrenFree, $leg->amount])
            ->toBe([2, 600, 1, 400, 0, 1600]);
    }
});

it('เที่ยวเดียวรายการเดียวกัน = 1,600', function () {
    expect(pcQuote(['outbound' => pcTrip()], 2, [8])->total)->toBe(1600);
});

it('เด็กอายุ 4 ปีหนึ่งคนคิด 0 บาท แต่นับเป็นเด็กฟรีของขานั้น', function () {
    $q = pcQuote(['outbound' => pcTrip()], 1, [4]);

    expect($q->total)->toBe(600)
        ->and($q->legs['outbound']->childrenFree)->toBe(1)
        ->and($q->legs['outbound']->childrenPaid)->toBe(0);
    // C5: ไม่มีการซื้อที่นั่งอัตโนมัติ เครื่องคิดเลขคิดเด็กเล็กฟรีเสมอ (การจองที่ไม่มีผู้ใหญ่ถูกปฏิเสธที่ BookingService ดู BookingPriceFreezeTest)
    expect(pcQuote(['outbound' => pcTrip()], 0, [4])->total)->toBe(0);
});

// C2: มีผู้ใหญ่ 1 คน (600) ให้เด็กเล็กนั่งตักได้ ราคาที่คาด = 600 + ราคาของเด็กตามอายุ
it('ขอบเขตอายุ: 4 ฟรี, 5 ราคาเด็ก, 11 ราคาเด็ก, 12 ราคาผู้ใหญ่', function (int $age, int $price) {
    expect(pcQuote(['outbound' => pcTrip()], 1, [$age])->total)->toBe(600 + $price);
})->with([[0, 0], [4, 0], [5, 400], [11, 400], [12, 600]]);

it('เด็กอายุ 12 ปีขึ้นไปถูกนับในจำนวนผู้ใหญ่ของขานั้น', function () {
    $leg = pcQuote(['outbound' => pcTrip()], 1, [12])->legs['outbound'];

    expect([$leg->adults, $leg->childrenPaid, $leg->childrenFree, $leg->amount])->toBe([2, 0, 0, 1200]);
});

it('ไม่มีเด็ก: ผู้ใหญ่ × ราคาผู้ใหญ่', function () {
    $leg = pcQuote(['outbound' => pcTrip()], 3, [])->legs['outbound'];

    expect([$leg->adults, $leg->childrenPaid, $leg->childrenFree, $leg->amount])->toBe([3, 0, 0, 1800]);
});

it('เส้นทางที่ไม่ได้ตั้งราคาเด็ก (null) ใช้ราคาผู้ใหญ่ของรอบนั้น', function () {
    $leg = pcQuote(['outbound' => pcTrip(450, null)], 1, [7])->legs['outbound'];

    expect($leg->childPrice)->toBe(450)->and($leg->amount)->toBe(900);
});

it('แต่ละขาใช้ราคาของรอบและเส้นทางของขานั้น และข้ามขาที่ไม่มี', function () {
    $q = pcQuote(['outbound' => pcTrip(600, 400), 'return' => null], 1, [6]);
    expect(array_keys($q->legs))->toBe(['outbound'])->and($q->total)->toBe(1000);

    $q = pcQuote(['outbound' => pcTrip(600, 400), 'return' => pcTrip(500, 300)], 1, [6]);
    expect($q->legs['return']->amount)->toBe(800)->and($q->total)->toBe(1800);
});

it('กฎอายุอ่านจาก config', function () {
    config(['ferry.child_free_max_age' => 2, 'ferry.child_max_age' => 9]);

    expect(pcQuote(['outbound' => pcTrip()], 0, [3])->total)->toBe(400)
        ->and(pcQuote(['outbound' => pcTrip()], 0, [10])->total)->toBe(600);
});

it('config อายุเด็กตั้งต้นเป็น 4 และ 11 เมื่อไม่ได้ตั้ง env', function () {
    expect(config('ferry.child_free_max_age'))->toBe(4)->and(config('ferry.child_max_age'))->toBe(11);
});
