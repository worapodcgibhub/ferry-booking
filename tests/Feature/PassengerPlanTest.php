<?php

use App\Models\Route;
use App\Models\Trip;
use App\Services\PriceCalculator;
use App\Support\FerrySettings;
use App\Support\LegPrice;
use App\Support\PassengerPlan;

/*
 * สูตรกลางของกฎเด็กเล็ก (ระยะ C1): PriceCalculator::plan()
 * ค่าเริ่มต้น: อายุเริ่มเก็บเงิน 5 (0–4 ฟรี นั่งกับผู้ปกครอง), 5–11 ราคาเด็ก, 12 ขึ้นไปราคาผู้ใหญ่
 * ที่นั่งที่ต้องกัน = ผู้ใหญ่ + ผู้จ่ายราคาเด็ก, คนบนเรือ = ทุกคน
 */
function ppPlan(int $adults, array $ages, array $bought = []): PassengerPlan
{
    return app(PriceCalculator::class)->plan($adults, $ages, $bought);
}

/** [ผู้ใหญ่ที่จ่าย, ผู้จ่ายราคาเด็ก, นั่งตัก, ที่นั่ง, คน] */
function ppCounts(PassengerPlan $p): array
{
    return [$p->adults, $p->childrenPaid(), $p->lap(), $p->seats(), $p->headcount()];
}

it('ค่าเริ่มต้นอายุเริ่มเก็บเงินคือ 5 และ plan เก็บค่าที่ใช้ไว้เป็น snapshot', function () {
    expect(FerrySettings::childChargeStartAge())->toBe(5)
        ->and(ppPlan(1, [])->startAge)->toBe(5);
});

it('เด็กเล็กไม่เกินจำนวนผู้ใหญ่ นั่งกับผู้ปกครอง ฟรีและไม่ใช้ที่นั่ง', function () {
    $p = ppPlan(1, [3]);
    expect($p->childStatuses)->toBe(['lap'])->and(ppCounts($p))->toBe([1, 0, 1, 1, 2]);

    $p = ppPlan(2, [0, 4]);
    expect($p->childStatuses)->toBe(['lap', 'lap'])->and(ppCounts($p))->toBe([2, 0, 2, 2, 4]);
});

it('ติ๊กซื้อที่นั่งให้เด็กเล็ก: คิดราคาเด็กและใช้ที่นั่ง', function () {
    $p = ppPlan(1, [3], [0]);

    expect($p->childStatuses)->toBe(['bought'])->and(ppCounts($p))->toBe([1, 1, 0, 2, 2]);
});

it('เด็กเล็กเกินจำนวนผู้ใหญ่: ระบบซื้อที่นั่งให้คนที่เกิน (อายุมากก่อน)', function () {
    $p = ppPlan(1, [1, 3]);
    expect($p->childStatuses)->toBe(['lap', 'auto'])->and(ppCounts($p))->toBe([1, 1, 1, 2, 3]);

    // อายุมากก่อน ไม่ว่าอยู่ลำดับไหน
    expect(ppPlan(1, [4, 0, 2])->childStatuses)->toBe(['auto', 'lap', 'auto']);
    // อายุเท่ากัน: คนท้ายรายการก่อน
    expect(ppPlan(1, [2, 2])->childStatuses)->toBe(['lap', 'auto']);
});

it('ลูกค้าติ๊กเองแล้ว ระบบซื้ออัตโนมัติเฉพาะที่ยังเกิน', function () {
    // ผู้ใหญ่ 1 เด็กเล็ก 2: ติ๊กคนแรกเอง อีกคนนั่งตักได้ ไม่มี auto
    expect(ppPlan(1, [1, 3], [0])->childStatuses)->toBe(['bought', 'lap']);
    // ผู้ใหญ่ 1 เด็กเล็ก 3: ติ๊ก 1 เหลือ 2 คน เกิน 1
    $p = ppPlan(1, [1, 2, 3], [0]);
    expect($p->childStatuses)->toBe(['bought', 'lap', 'auto'])->and(ppCounts($p))->toBe([1, 2, 1, 3, 4]);
});

it('เด็กอายุถึงเกณฑ์จ่ายราคาเด็ก ไม่ถูกนับเป็นผู้ดูแล และเด็กอายุเกิน 11 นับเป็นผู้ใหญ่ ดูแลเด็กเล็กได้', function () {
    expect(ppPlan(1, [5, 11])->childStatuses)->toBe(['child', 'child']);
    expect(ppCounts(ppPlan(1, [5, 11])))->toBe([1, 2, 0, 3, 3]);

    // ผู้ใหญ่ 1 + เด็ก 12 ปี (นับเป็นผู้ใหญ่) ดูแลเด็กเล็ก 2 คนได้ ไม่มี auto
    $p = ppPlan(1, [12, 2, 3]);
    expect($p->childStatuses)->toBe(['adult', 'lap', 'lap'])->and(ppCounts($p))->toBe([2, 0, 2, 2, 4]);
});

it('ซื้อที่นั่งได้เฉพาะเด็กเล็ก: index ผิด ซ้ำ เกินจำนวน หรือไม่ใช่จำนวนเต็ม ถูกปฏิเสธ', function (array $ages, array $bought) {
    expect(fn () => ppPlan(1, $ages, $bought))->toThrow(InvalidArgumentException::class);
})->with([
    'เด็กอายุถึงเกณฑ์แล้ว' => [[5], [0]],
    'อายุเกินเด็ก' => [[12], [0]],
    'index เกินจำนวนเด็ก' => [[3], [1]],
    'index ติดลบ' => [[3], [-1]],
    'ซ้ำ' => [[3, 2], [0, 0]],
    'สตริง' => [[3], ['0']],
]);

it('อายุเริ่มเก็บเงิน = 0: ไม่มีเด็กฟรี เด็ก 0–11 ปีจ่ายราคาเด็กและใช้ที่นั่งทุกคน', function () {
    FerrySettings::setChildChargeStartAge(0);

    $p = ppPlan(1, [0, 4, 11]);
    expect($p->childStatuses)->toBe(['child', 'child', 'child'])->and(ppCounts($p))->toBe([1, 3, 0, 4, 4])
        ->and($p->startAge)->toBe(0);
    // ไม่มีเด็กเล็กให้ติ๊ก
    expect(fn () => ppPlan(1, [0], [0]))->toThrow(InvalidArgumentException::class);
});

it('อายุเริ่มเก็บเงิน = 12: เด็ก 0–11 ปีเป็นเด็กเล็กทั้งหมด ไม่มีช่วงราคาเด็กตามอายุ (จ่ายราคาเด็กเฉพาะที่ซื้อที่นั่ง/เกินผู้ใหญ่)', function () {
    FerrySettings::setChildChargeStartAge(12);

    $p = ppPlan(2, [11, 5]);
    expect($p->childStatuses)->toBe(['lap', 'lap'])->and(ppCounts($p))->toBe([2, 0, 2, 2, 4]);
    expect(ppPlan(1, [11, 5])->childStatuses)->toBe(['auto', 'lap']);
    expect(ppPlan(1, [11], [0])->childStatuses)->toBe(['bought']);
    // 12 ปีขึ้นไปยังเป็นผู้ใหญ่
    expect(ppPlan(1, [12])->childStatuses)->toBe(['adult']);
});

it('เปลี่ยนอายุเริ่มเก็บเงินแล้ว ราคา (quote) และการจัดกลุ่มเปลี่ยนตาม', function () {
    $trip = (new Trip(['price' => 600]))->setRelation('route', new Route(['child_price' => 400]));
    $quote = fn () => app(PriceCalculator::class)->quote(['outbound' => $trip], 1, [4])->total;

    expect($quote())->toBe(600);                           // ค่าเริ่มต้น 5: เด็ก 4 ขวบฟรี
    FerrySettings::setChildChargeStartAge(4);
    expect($quote())->toBe(1000)                           // เกณฑ์ 4: เด็ก 4 ขวบจ่ายราคาเด็ก
        ->and(app(PriceCalculator::class)->classify([3, 4, 12]))->toBe([1, 1, 1]);
});

it('LegPrice::seats ไม่นับเด็กเล็กฟรี', function () {
    expect((new LegPrice('outbound', 2, 600, 1, 400, 2, 1600))->seats())->toBe(3);
});
