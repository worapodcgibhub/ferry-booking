<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/*
 * สภาพ APP_ENV=production: หน้าจองใหม่ (/reserve) และคำขอ Livewire ของมันต้องใช้ได้ ส่วนหน้าสำหรับพัฒนายังปิด
 * ยิงผ่าน HTTP จริง (ไม่ใช่ Livewire::test) เพื่อให้ middleware ของเส้นทางและ persistent middleware ทำงาน
 */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

/** ส่งคำขอ Livewire update แบบเดียวกับเบราว์เซอร์ จาก snapshot ในหน้าที่เปิดมา คืนข้อมูล state หลังเรียกเมธอด */
function prodLivewireCall($test, string $pageHtml, string|array $method): array
{
    expect(preg_match('/wire:snapshot="([^"]+)"/', $pageHtml, $m))->toBe(1);

    $response = $test->withSession(['_token' => 'prod-token'])->postJson(app('livewire')->getUpdateUri(), [
        '_token' => 'prod-token',
        'components' => [[
            'snapshot' => htmlspecialchars_decode($m[1], ENT_QUOTES),
            'updates' => (object) [],
            // string = เมธอดเดียวไม่มีพารามิเตอร์, array = รายการ [เมธอด, พารามิเตอร์] เรียกต่อกันในคำขอเดียว
            'calls' => array_map(
                fn ($call) => ['path' => '', 'method' => $call[0], 'params' => $call[1]],
                is_string($method) ? [[$method, []]] : $method,
            ),
        ]],
    ], ['X-Livewire' => 'true'])->assertOk();

    return json_decode($response->json('components.0.snapshot'), true)['data'];
}

it('production: เปิด /reserve ได้', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get(reserveUrl())->assertOk()->assertSee('เลือกรอบเรือ');
    $this->get('/reserve')->assertRedirect(route('home')); // ไม่มีค่าค้นหา = กลับหน้าแรก
});

it('production: คำขอ Livewire ของ wizard ทำงาน (เลือกรอบแล้วกดถัดไปจากขั้น 1 ไปขั้น 2)', function () {
    app()->detectEnvironment(fn () => 'production');
    $html = $this->get(reserveUrl())->assertOk()->getContent();

    // ค่าค้นหาของ reserveUrl(): เส้นทางขาไปแรก เที่ยวเดียว วันนี้ ผู้ใหญ่ 1 คน
    $options = app(\App\Services\WizardOptions::class);
    $port = $options->originPorts()->first();
    $route = $options->outboundRoute($port->id, $options->islandsFrom($port->id)->first()->id);
    $trip = \App\Models\Trip::where('route_id', $route->id)->where('departs_at', '>', now())
        ->whereDate('departs_at', today()->toDateString())->orderBy('departs_at')->firstOrFail();

    expect(prodLivewireCall($this, $html, [['pickOutbound', [$trip->id]], ['next', []]])['step'])->toBe(2);
});

it('นอก local: หน้าคู่มือคอมโพเนนต์สำหรับพัฒนายังปิด', function (string $env) {
    app()->detectEnvironment(fn () => $env);

    $this->get('/dev/styleguide')->assertNotFound();
})->with(['production', 'staging']);

it('production: หลังบ้านยังต้องเข้าสู่ระบบ และหน้าที่จำกัดเจ้าของยังปิดสำหรับเจ้าหน้าที่', function () {
    app()->detectEnvironment(fn () => 'production');

    foreach (['/admin', '/admin/bookings', '/admin/trips', '/admin/users'] as $url) {
        $this->get($url)->assertRedirect(route('login'));
    }
    $this->actingAs(User::where('email', 'staff@demo.test')->firstOrFail())->get('/admin/users')->assertForbidden();
});
