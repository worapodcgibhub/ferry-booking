<?php

use App\Support\ThaiPhone;

it('normalize เบอร์ไทยเป็นตัวเลขล้วนขึ้นต้นด้วย 0', function (string $input, string $expected) {
    expect(ThaiPhone::normalize($input))->toBe($expected);
})->with([
    ['081-234-5678', '0812345678'],
    ['081 234 5678', '0812345678'],
    ['+66 81 234 5678', '0812345678'],
    ['66812345678', '0812345678'],
    ['02-123-4567', '021234567'],
    [' 0891234567 ', '0891234567'],
]);

it('ยอมรับมือถือ 10 หลัก (06/08/09) และเบอร์บ้าน 9 หลัก (02–07)', function (string $phone) {
    expect(ThaiPhone::isValid($phone))->toBeTrue();
})->with(['0812345678', '061-234-5678', '+66 91 234 5678', '02-123-4567', '038-123-456', '053123456']);

it('ปฏิเสธเบอร์ที่รูปแบบไม่ใช่เบอร์ไทย', function (string $phone) {
    expect(ThaiPhone::isValid($phone))->toBeFalse();
})->with(['', '081234567', '08123456789', '0112345678', '1812345678', '08X-XXX-XXXX', 'abc', '021234567890', '0812-345-678a']);

it('จัดรูปแบบเบอร์ที่ normalize แล้วสำหรับแสดงผล', function (string $input, string $expected) {
    expect(ThaiPhone::format($input))->toBe($expected);
})->with([
    ['0812345678', '081-234-5678'],
    ['+66 89 765 4321', '089-765-4321'],
    ['021234567', '02-123-4567'],
    ['038123456', '038-123-456'],
    ['12345', '12345'],
]);
