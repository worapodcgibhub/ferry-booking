<?php

use App\Models\Setting;
use App\Support\FerrySettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/*
 * ค่าตั้งค่า "อายุเริ่มเก็บเงิน": ค่าในตาราง settings > env เดิม (FERRY_CHILD_FREE_MAX_AGE + 1) > 5
 * ต้องใช้ได้โดยไม่ต้องรัน seeder และไม่ทำให้เว็บล่มบนฐานที่ยังไม่ได้ migrate
 */
function fsMigration(): object
{
    return require database_path('migrations/2026_12_12_000001_create_settings_table.php');
}

it('ไม่มีแถวในตาราง: ใช้ 5 (env เดิม 4 + 1) โดยไม่ต้อง seed', function () {
    expect(Setting::count())->toBe(0)
        ->and(FerrySettings::childChargeStartAge())->toBe(5)
        ->and(FerrySettings::maxChildChargeStartAge())->toBe(12);
});

it('ไม่มีแถว: ตาม env อายุฟรีเดิมบน host (+1)', function () {
    config(['ferry.child_free_max_age' => 2]);

    expect(FerrySettings::childChargeStartAge())->toBe(3);
});

it('บันทึกแล้วใช้ค่าในตาราง และล้าง cache ทันที', function () {
    expect(FerrySettings::childChargeStartAge())->toBe(5); // cache ค่า "ไม่มีแถว" ไว้ก่อน

    FerrySettings::setChildChargeStartAge(3);
    expect(FerrySettings::childChargeStartAge())->toBe(3)
        ->and(Setting::where('key', FerrySettings::CHILD_CHARGE_START_AGE)->value('value'))->toBe('3');

    FerrySettings::setChildChargeStartAge(7);
    expect(FerrySettings::childChargeStartAge())->toBe(7)->and(Setting::count())->toBe(1);
});

it('ค่าสุดขอบ 0 และ 12 บันทึกได้ นอกช่วงถูกปฏิเสธและไม่เปลี่ยนค่าเดิม', function () {
    FerrySettings::setChildChargeStartAge(0);
    expect(FerrySettings::childChargeStartAge())->toBe(0);
    FerrySettings::setChildChargeStartAge(12);
    expect(FerrySettings::childChargeStartAge())->toBe(12);

    expect(fn () => FerrySettings::setChildChargeStartAge(13))->toThrow(InvalidArgumentException::class)
        ->and(fn () => FerrySettings::setChildChargeStartAge(-1))->toThrow(InvalidArgumentException::class)
        ->and(FerrySettings::childChargeStartAge())->toBe(12);
});

it('ค่าในตารางที่ใช้ไม่ได้ (ไม่ใช่ตัวเลข หรือเกินอายุเด็กสูงสุดที่ลดลงภายหลัง) ใช้ค่า fallback', function () {
    Setting::create(['key' => FerrySettings::CHILD_CHARGE_START_AGE, 'value' => 'abc']);
    expect(FerrySettings::childChargeStartAge())->toBe(5);

    Setting::where('key', FerrySettings::CHILD_CHARGE_START_AGE)->update(['value' => '12']);
    Cache::flush();
    config(['ferry.child_max_age' => 9]);
    expect(FerrySettings::childChargeStartAge())->toBe(5);
});

it('ตาราง settings ยังไม่ถูกสร้าง (host ที่ยังไม่ migrate): ใช้ fallback ไม่ล้ม และไม่ cache ความล้มเหลว', function () {
    fsMigration()->down();
    Cache::flush();
    expect(Schema::hasTable('settings'))->toBeFalse()
        ->and(FerrySettings::childChargeStartAge())->toBe(5);

    fsMigration()->up();
    Setting::create(['key' => FerrySettings::CHILD_CHARGE_START_AGE, 'value' => '3']);
    expect(FerrySettings::childChargeStartAge())->toBe(3);
});
