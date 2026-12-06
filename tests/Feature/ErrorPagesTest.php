<?php

use Illuminate\Support\Facades\Route;

// หน้า error ต้องเป็นภาษาไทยตาม CI ไม่โชว์รายละเอียดทางเทคนิค ที่ APP_DEBUG=false (เหมือน production)

beforeEach(function () {
    config(['app.debug' => false]);
    Route::get('/_t/abort/{code}', fn (int $code) => abort($code, $code === 403 ? 'เฉพาะเจ้าของระบบเท่านั้น' : ''));
    Route::get('/_t/boom', fn () => throw new RuntimeException('SECRET-DB-PASSWORD-xyz /var/www/app/Foo.php'));
});

$pages = [
    403 => ['ไม่มีสิทธิ์เข้าถึงหน้านี้', 'เฉพาะเจ้าของระบบเท่านั้น'],
    404 => ['ไม่พบหน้านี้', 'ตรวจสอบการจอง'],
    419 => ['หน้านี้หมดอายุ', 'กลับไปเริ่มจองใหม่'],
    429 => ['ทำรายการถี่เกินไป', 'กลับหน้าแรก'],
    500 => ['ระบบขัดข้องชั่วคราว', 'กลับหน้าแรก'],
    503 => ['ปิดปรับปรุงระบบชั่วคราว', 'โหลดหน้าใหม่'],
];

foreach ($pages as $code => [$title, $extra]) {
    it("shows a Thai $code page without technical details", function () use ($code, $title, $extra) {
        $res = $this->get("/_t/abort/$code");
        $res->assertStatus($code)->assertSee($title)->assertSee($extra)->assertSee('กลับหน้าแรก', false)
            ->assertSee('lang="th"', false)->assertSee('data-error-page="'.$code.'"', false)
            ->assertDontSee('Whoops')->assertDontSee('Illuminate')->assertDontSee('Stack trace')->assertDontSee('Server Error')
            ->assertDontSee('Too Many Requests')->assertDontSee('Not Found')->assertDontSee('Page Expired');
        expect($res->getContent())->toContain('href="'.url('/').'"');
    });
}

it('hides exception text and paths on a real 500 when debug is off', function () {
    $res = $this->get('/_t/boom');
    $res->assertStatus(500)->assertSee('ระบบขัดข้องชั่วคราว')
        ->assertDontSee('SECRET-DB-PASSWORD')->assertDontSee('/var/www')->assertDontSee('RuntimeException')->assertDontSee('Foo.php');
});

it('offers the other 4xx/5xx codes the same Thai page', function (int $code) {
    $this->get("/_t/abort/$code")->assertStatus($code)->assertSee('กลับหน้าแรก', false)->assertDontSee('Method Not Allowed');
})->with([405, 413, 422, 502]);

it('does not echo an English 403 message but shows a Thai one', function () {
    $this->get('/_t/abort/403')->assertSee('เฉพาะเจ้าของระบบเท่านั้น');
    Route::get('/_t/forbidden-en', fn () => abort(403, 'This action is unauthorized.'));
    $this->get('/_t/forbidden-en')->assertStatus(403)->assertDontSee('This action is unauthorized.')->assertSee('บัญชีของคุณไม่มีสิทธิ์เปิดหน้านี้');
});

it('shows the retry hint on 429 when Retry-After is present', function () {
    Route::get('/_t/throttled', fn () => throw new \Illuminate\Http\Exceptions\ThrottleRequestsException('x', null, ['Retry-After' => 90]));
    $this->get('/_t/throttled')->assertStatus(429)->assertSee('ประมาณ 2 นาที');
});

it('shows the LINE box only when FERRY_LINE_URL is set', function () {
    config(['ferry.line_url' => 'https://line.me/ti/p/~ferry-test']);
    $this->get('/_t/abort/404')->assertSee('data-contact-line', false)->assertSee('https://line.me/ti/p/~ferry-test', false);
    config(['ferry.line_url' => '']);
    $this->get('/_t/abort/404')->assertDontSee('data-contact-line', false);
});

it('uses the brand colours and works without the vite manifest', function () {
    $html = $this->get('/_t/abort/500')->getContent();
    expect($html)->toContain('#0558c8')->toContain("'Prompt'");
});

it('renders the real 404 for an unknown URL and for a guessed booking token', function () {
    $this->get('/no-such-page')->assertStatus(404)->assertSee('ไม่พบหน้านี้');
    $this->get('/booking/'.str_repeat('A', 48))->assertStatus(404)->assertSee('ไม่พบหน้านี้');
});

it('shows the Thai 403 page to staff on owner-only admin routes', function () {
    $staff = \App\Models\User::factory()->create(['role' => 'staff']);
    $this->actingAs($staff)->get('/admin/routes')->assertStatus(403)->assertSee('เฉพาะเจ้าของระบบเท่านั้น')->assertSee('ไม่มีสิทธิ์เข้าถึงหน้านี้');
});
