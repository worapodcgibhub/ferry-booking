<?php

use App\Livewire\Admin\Routes;
use App\Models\Route;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->actingAs(User::where('email', 'owner@demo.test')->firstOrFail());
    $this->route1 = Route::findOrFail(1);
});

function editRoute(Route $r)
{
    return Livewire::test(Routes::class)->call('edit', $r->id);
}

it('แก้ราคาเด็กต่อเส้นทางได้ และแสดงในรายการ', function () {
    editRoute($this->route1)->set('childPrice', '300')->call('save')->assertHasNoErrors()->assertSee('บันทึกเส้นทางแล้ว');

    expect($this->route1->fresh()->child_price)->toBe(300);
    Livewire::test(Routes::class)->assertSee('300 บาท')->assertSee('เท่าผู้ใหญ่');
});

it('เว้นว่าง = เท่าราคาผู้ใหญ่ (null)', function () {
    $this->route1->update(['child_price' => 200]);

    editRoute($this->route1)->assertSet('childPrice', '200')->set('childPrice', '')->call('save')->assertHasNoErrors();

    expect($this->route1->fresh()->child_price)->toBeNull();
});

it('ราคาเด็กเป็น 0 ได้ (ฟรี)', function () {
    editRoute($this->route1)->set('childPrice', '0')->call('save')->assertHasNoErrors();

    expect($this->route1->fresh()->child_price)->toBe(0);
});

it('ปฏิเสธค่าติดลบ ทศนิยม ตัวอักษร', function (string $bad) {
    editRoute($this->route1)->set('childPrice', $bad)->call('save')->assertHasErrors(['childPrice']);

    expect($this->route1->fresh()->child_price)->toBeNull();
})->with(['-5', '12.5', 'abc', '1e3', '9999999']);

it('ปฏิเสธราคาเด็กที่เกินราคาผู้ใหญ่ของเที่ยวที่เปิดขายอยู่', function () {
    $min = (int) Trip::where('route_id', 1)->where('status', 'open')->where('departs_at', '>', now())->min('price');
    expect($min)->toBeGreaterThan(0);

    editRoute($this->route1)->set('childPrice', (string) ($min + 1))->call('save')->assertHasErrors(['childPrice'])->assertSee("ไม่เกินราคาผู้ใหญ่ ({$min} บาท)");
    expect($this->route1->fresh()->child_price)->toBeNull();

    editRoute($this->route1)->set('childPrice', (string) $min)->call('save')->assertHasNoErrors(); // เท่ากันได้
    expect($this->route1->fresh()->child_price)->toBe($min);
});

it('หน้าเส้นทางของเจ้าของระบบมีคอลัมน์ราคาเด็ก', function () {
    $this->get('/admin/routes')->assertOk()->assertSee('ราคาเด็ก');
});
