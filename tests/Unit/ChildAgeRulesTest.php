<?php

use App\Support\ChildAgeRules;

/*
 * ค่าอายุเด็กจาก env (FERRY_CHILD_FREE_MAX_AGE, FERRY_CHILD_MAX_AGE)
 * ว่าง/ไม่ใช่จำนวนเต็ม >= 0 → ค่าเริ่มต้น 4 และ 11 (ไม่ใช่ 0) และอายุฟรีต้องไม่เกินอายุเด็ก
 */

it('ค่าถูกต้องใช้ตามที่ตั้ง (ทั้ง int และสตริงตัวเลข)', function () {
    expect(ChildAgeRules::resolve('3', '9'))->toBe([3, 9])
        ->and(ChildAgeRules::resolve(4, 11))->toBe([4, 11])
        ->and(ChildAgeRules::resolve('0', '0'))->toBe([0, 0])
        ->and(ChildAgeRules::resolve(' 5 ', '10'))->toBe([5, 10]);
});

it('ค่าว่างหรือไม่ใช่จำนวนเต็ม >= 0 ใช้ค่าเริ่มต้นของช่องนั้น', function (mixed $bad) {
    expect(ChildAgeRules::resolve($bad, '9'))->toBe([4, 9])
        ->and(ChildAgeRules::resolve('2', $bad))->toBe([2, 11]);
})->with(['ว่าง' => '', 'null' => null, 'ข้อความ' => 'abc', 'ทศนิยม' => '4.5', 'ติดลบ' => '-1', 'bool' => true, 'float' => 4.0]);

it('อายุฟรีมากกว่าอายุเด็ก ใช้ค่าเริ่มต้นทั้งคู่', function () {
    expect(ChildAgeRules::resolve('12', '11'))->toBe([4, 11])
        ->and(ChildAgeRules::resolve('5', ''))->toBe([5, 11])
        ->and(ChildAgeRules::resolve('', '3'))->toBe([4, 11]);
});
