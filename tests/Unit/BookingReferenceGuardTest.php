<?php

use App\Services\BookingReference;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
 * ไม่ใช้ RefreshDatabase (ซึ่งห่อทุกเทสต์ด้วยธุรกรรม) เพื่อเรียกนอกธุรกรรมได้จริง
 * นอกธุรกรรม upsert กับการอ่านค่ากลับจะ commit แยกกัน ธุรกรรมอื่นแทรกได้ → ได้เลขซ้ำกัน
 */
uses(TestCase::class);

it('ต้องเรียกออกเลขภายในธุรกรรมเท่านั้น', function () {
    expect(DB::transactionLevel())->toBe(0)
        ->and(fn () => app(BookingReference::class)->next())->toThrow(LogicException::class, 'ภายในธุรกรรม');
});
