<?php

use App\Livewire\Admin\Settings;
use App\Models\Setting;
use App\Models\User;
use App\Support\FerrySettings;
use Database\Seeders\DatabaseSeeder;
use Livewire\Livewire;

/*
 * หน้าตั้งค่าหลังบ้าน: "อายุเริ่มเก็บเงิน" ค่าเดียว เฉพาะเจ้าของระบบ จำนวนเต็ม 0–12
 */
beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->owner = User::where('email', 'owner@demo.test')->firstOrFail();
    $this->staff = User::where('email', 'staff@demo.test')->firstOrFail();
});

it('เจ้าของระบบเปิดหน้าตั้งค่าได้ และเห็นเมนู ส่วนเจ้าหน้าที่ถูกปฏิเสธ และไม่เห็นเมนู', function () {
    $this->actingAs($this->owner)->get(route('admin.settings'))->assertOk()
        ->assertSee('อายุเริ่มเก็บเงิน (ปี)')->assertSee('href="'.route('admin.settings').'"', false);

    $this->actingAs($this->staff)->get(route('admin.settings'))->assertForbidden();
    $this->actingAs($this->staff)->get(route('admin.dashboard'))->assertOk()->assertDontSee('href="'.route('admin.settings').'"', false);
});

it('ยังไม่เข้าสู่ระบบ: พาไปหน้าเข้าสู่ระบบ', function () {
    $this->get(route('admin.settings'))->assertRedirect(route('login'));
});

it('component ตรวจสิทธิ์เองทั้งตอนเปิดและตอนบันทึก (คำขอ Livewire ส่งตรงได้)', function () {
    Livewire::actingAs($this->staff)->test(Settings::class)->assertForbidden();

    $c = Livewire::actingAs($this->owner)->test(Settings::class);
    $this->actingAs($this->staff);
    $c->set('chargeStartAge', '3')->call('save')->assertForbidden();
    expect(Setting::count())->toBe(0)->and(FerrySettings::childChargeStartAge())->toBe(5);
});

it('ค่าเริ่มต้นแสดง 5 และช่วงอายุ 0–4 ฟรี, 5–11 ราคาเด็ก, 12 ขึ้นไปผู้ใหญ่', function () {
    Livewire::actingAs($this->owner)->test(Settings::class)
        ->assertSet('chargeStartAge', '5')
        ->assertSeeInOrder(['data-age-bands', '0–4 ปี', '5–11 ปี', '12 ปีขึ้นไป']);
});

it('บันทึกค่าใหม่ได้ และมีผลกับการตั้งค่าทันที', function () {
    Livewire::actingAs($this->owner)->test(Settings::class)
        ->set('chargeStartAge', ' 3 ')->call('save')->assertHasNoErrors()
        ->assertSet('chargeStartAge', '3')->assertSet('flash', 'บันทึกการตั้งค่าแล้ว มีผลกับการจองใหม่ การจองเดิมไม่เปลี่ยนยอดและที่นั่ง');

    expect(FerrySettings::childChargeStartAge())->toBe(3);
    Livewire::actingAs($this->owner)->test(Settings::class)->assertSet('chargeStartAge', '3')
        ->assertSeeInOrder(['data-age-bands', '0–2 ปี', '3–11 ปี', '12 ปีขึ้นไป']);
});

it('ค่าสุดขอบ 0: ไม่มีช่วงฟรี เด็ก 0–11 ปีราคาเด็ก', function () {
    Livewire::actingAs($this->owner)->test(Settings::class)
        ->set('chargeStartAge', '0')->call('save')->assertHasNoErrors();

    expect(FerrySettings::childChargeStartAge())->toBe(0);
    Livewire::actingAs($this->owner)->test(Settings::class)
        ->assertSeeInOrder(['data-age-bands', 'ฟรี นั่งกับผู้ปกครอง', 'ไม่มี', 'ราคาเด็ก', '0–11 ปี', 'ราคาผู้ใหญ่', '12 ปีขึ้นไป']);
});

it('ค่าสุดขอบ 12: เด็ก 0–11 ปีฟรีทั้งหมด ไม่มีช่วงราคาเด็กตามอายุ', function () {
    Livewire::actingAs($this->owner)->test(Settings::class)
        ->set('chargeStartAge', '12')->call('save')->assertHasNoErrors();

    expect(FerrySettings::childChargeStartAge())->toBe(12);
    Livewire::actingAs($this->owner)->test(Settings::class)
        ->assertSeeInOrder(['data-age-bands', 'ฟรี นั่งกับผู้ปกครอง', '0–11 ปี', 'ราคาเด็ก', 'ไม่มี', 'ราคาผู้ใหญ่', '12 ปีขึ้นไป']);
});

it('ค่าที่ไม่ใช่จำนวนเต็ม 0–12 ถูกปฏิเสธ และไม่บันทึก', function (string $bad) {
    Livewire::actingAs($this->owner)->test(Settings::class)
        ->set('chargeStartAge', $bad)->call('save')->assertHasErrors('chargeStartAge');

    expect(Setting::count())->toBe(0)->and(FerrySettings::childChargeStartAge())->toBe(5);
})->with(['13', '-1', '4.5', 'abc', '', '+5', '1e1', '100']);
