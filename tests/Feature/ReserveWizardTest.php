<?php

use App\Livewire\Reserve\Wizard;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Wizard จองเรือ ขั้น 1–3 (/reserve เปิดเฉพาะ local) ข้อมูลจาก DatabaseSeeder บน SQLite :memory:
 * เวลาตั้งตายตัวเป็นเวลาไทยเสมอ: 5 ธ.ค. 2026 09:00 น. (รอบ 08:00 ของวันนี้ออกไปแล้ว)
 */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

function wz()
{
    return Livewire::test(Wizard::class);
}

function pid(string $name): int
{
    return Port::where('name', $name)->value('id');
}

function iid(string $slug): int
{
    return Island::where('slug', $slug)->value('id');
}

// ---------- เส้นทาง ----------

it('เปิด /reserve ได้เฉพาะ local และไม่ชนกับหน้าจองเดิม', function () {
    app()->detectEnvironment(fn () => 'local');
    $this->get('/reserve')->assertOk()->assertSee('เลือกข้อมูลเรือ');

    foreach (['testing', 'production', 'staging'] as $env) {
        app()->detectEnvironment(fn () => $env);
        $this->get('/reserve')->assertNotFound();
    }
    expect(route('reserve', absolute: false))->toBe('/reserve');
});

// ---------- ขั้น 1 ----------

it('ค่าเริ่มต้น: ไป-กลับ ท่าแรก เกาะแรก ขากลับจากเกาะเดียวกันกลับท่าเดิม วันนี้', function () {
    wz()->assertSet('step', 1)
        ->assertSet('tripType', 'round')
        ->assertSet('outPortId', pid('ท่าเรือตราด'))
        ->assertSet('outIslandId', iid('koh-kood'))
        ->assertSet('retIslandId', iid('koh-kood'))
        ->assertSet('retPortId', pid('ท่าเรือตราด'))
        ->assertSet('outDate', '2026-12-05')
        ->assertSet('retDate', '2026-12-05')
        ->assertSee('เลือกข้อมูลเรือ')->assertSee('1/6');
});

it('สลับเที่ยวเดียว/ไป-กลับแล้วช่องขากลับซ่อน/แสดง', function () {
    wz()->assertSeeHtml('data-section="return"')
        ->set('tripType', 'oneway')->assertDontSeeHtml('data-section="return"')->assertSee('1/5')
        ->set('tripType', 'round')->assertSeeHtml('data-section="return"')->assertSee('1/6');
});

it('ต้นทางขาไปเป็น dropdown ท่าเรือ ปลายทางเป็น radio เฉพาะเกาะที่มีเส้นทางจริง', function () {
    wz()->assertSeeHtml('<select id="f-outPortId"')
        ->assertSeeHtml('name="outIslandId" value="'.iid('koh-kood').'"')
        ->assertDontSeeHtml('name="outIslandId" value="'.iid('koh-mak').'"')
        ->set('outPortId', pid('ท่าเรือแหลมงอบ'))
        ->assertSet('outIslandId', iid('koh-mak'))
        ->assertSeeHtml('name="outIslandId" value="'.iid('koh-mak').'"')
        ->assertDontSeeHtml('name="outIslandId" value="'.iid('koh-kood').'"');
});

it('ขากลับตามเกาะปลายทางขาไปจนกว่าผู้ใช้เลือกเกาะขากลับเอง และท่าปลายทางขากลับมีเฉพาะท่าที่มีเส้นทางจริง', function () {
    $c = wz()->set('outPortId', pid('ท่าเรือแหลมงอบ'))
        ->assertSet('retIslandId', iid('koh-mak'))
        ->assertSet('retPortId', pid('ท่าเรือแหลมงอบ'));

    // เลือกเกาะขากลับเอง: ไปเกาะหมาก กลับจากเกาะกูดเข้าตราด
    $c->set('retIslandId', iid('koh-kood'))
        ->assertSet('retPortId', pid('ท่าเรือตราด'))
        ->assertViewHas('retPorts', fn ($ports) => $ports->pluck('name')->all() === ['ท่าเรือตราด'])
        ->assertSeeHtml('<select id="f-retPortId"');

    // เปลี่ยนท่าขาไปภายหลัง ไม่เขียนทับเกาะขากลับที่ผู้ใช้เลือกเอง
    $c->set('outPortId', pid('ท่าเรือตราด'))->assertSet('retIslandId', iid('koh-kood'));
});

it('ไปต่อขั้น 2 ได้เมื่อเป็นคู่ที่มีเส้นทางจริง และปฏิเสธคู่ที่ไม่มีเส้นทางด้วยข้อความภาษาไทย', function () {
    wz()->call('next')->assertHasNoErrors()->assertSet('step', 2);

    wz()->set('outIslandId', iid('koh-mak'))->call('next')
        ->assertHasErrors(['outIslandId'])->assertSee('ยังไม่มีเรือจากท่านี้ไปเกาะที่เลือก')->assertSet('step', 1);

    wz()->set('retPortId', pid('ท่าเรือแหลมงอบ'))->call('next')
        ->assertHasErrors(['retPortId'])->assertSee('ยังไม่มีเรือขากลับจากเกาะที่เลือกไปท่านี้')->assertSet('step', 1);

    // เที่ยวเดียวไม่ตรวจขากลับ
    wz()->set('retPortId', pid('ท่าเรือแหลมงอบ'))->set('tripType', 'oneway')->call('next')
        ->assertHasNoErrors()->assertSet('step', 2);
});

it('เส้นทางที่ถูกปิดใช้งานเลือกไม่ได้', function () {
    Route::where('origin_port_id', pid('ท่าเรือเกาะกูด'))->update(['is_active' => false]);

    wz()->set('retIslandId', iid('koh-kood'))->call('next')
        ->assertHasErrors(['retPortId'])->assertSet('step', 1);
});
