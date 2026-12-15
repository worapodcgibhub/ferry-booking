<?php

use App\Livewire\Reserve\Wizard;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Services\BookingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Responsive R1: เปลือก x-layouts.mobile แบบ wide (เฉพาะ wizard) + wizard ขั้น 1 สองคอลัมน์ตั้งแต่จุดเปลี่ยน split
 * กฎคุม E2E: ย้ายด้วย CSS เท่านั้น element ที่ E2E หาเป็นตัวเดียวต้องมีตัวเดียวทุกขั้น
 */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

function rspvPort(string $name): int
{
    return Port::where('name', $name)->value('id');
}

function rspvRoute(string $from, string $to): Route
{
    return Route::where('origin_port_id', rspvPort($from))->where('destination_port_id', rspvPort($to))->firstOrFail();
}

function rspvQuery(): array
{
    return ['origin' => (string) rspvPort('ท่าเรือตราด'), 'dest' => (string) rspvPort('ท่าเรือเกาะกูด'), 'type' => 'round', 'date' => '2026-12-06', 'ret' => '2026-12-07', 'adults' => '2'];
}

function rspvOutTrip(): Trip
{
    return Trip::where('route_id', rspvRoute('ท่าเรือตราด', 'ท่าเรือเกาะกูด')->id)->where('departs_at', '2026-12-06 11:00:00')->firstOrFail();
}

function rspvRetTrip(): Trip
{
    return Trip::where('route_id', rspvRoute('ท่าเรือเกาะกูด', 'ท่าเรือตราด')->id)->where('departs_at', '2026-12-07 13:00:00')->firstOrFail();
}

it('จุดเปลี่ยน split และความกว้าง site ตั้งไว้ที่เดียวใน @theme และ wizard ไม่ใช้ md: สำหรับสองคอลัมน์', function () {
    $css = file_get_contents(resource_path('css/app.css'));
    expect(substr_count($css, '--breakpoint-split:'))->toBe(1)
        ->and(substr_count($css, '--container-site:'))->toBe(1);
    // เปลี่ยนจุดเปลี่ยนได้ที่เดียว: wizard และเปลือกใช้ split: ไม่ผูกกับ md:
    foreach (['views/livewire/reserve/wizard.blade.php', 'views/components/layouts/mobile.blade.php'] as $file) {
        expect(file_get_contents(resource_path($file)))->not->toContain('md:');
    }
});

it('หน้า wizard ใช้เปลือก wide: header เว็บไซต์ (ซ่อนบนมือถือ) เมนู "จองตั๋ว" ถูกเลือก กรอบมือถือ 480px เดิมยังอยู่', function () {
    $html = $this->get(route('reserve', rspvQuery()))->assertOk()->getContent();

    expect($html)->toContain('data-shell="wide"')
        ->toContain('max-w-[480px]')->toContain('split:max-w-site')
        ->toMatch('/<header class="[^"]*\bhidden\b[^"]*\bsplit:block\b[^"]*"[^>]*data-site-header/')
        ->toMatch('/aria-current="page"\s+class="[^"]*text-primary[^"]*">จองตั๋ว</')
        ->and(substr_count($html, 'data-site-header'))->toBe(1);
});

it('หน้าสถานะการจอง (R3b) และหน้าชำระเงิน (R2) ใช้เปลือก wide: header เว็บไซต์ตัวเดียว (ซ่อนบนมือถือ) กรอบมือถือ 480px เดิมยังอยู่', function () {
    $b = app(BookingService::class)->create(['outbound_trip_id' => rspvOutTrip()->id, 'passengers' => 1, 'contact_name' => 'ทดสอบ',
        'contact_phone' => '0812345678', 'contact_email' => 'rs@example.test', 'idempotency_key' => bin2hex(random_bytes(8))]);

    $html = $this->get(route('booking.show', $b->access_token))->assertOk()->getContent();
    expect($html)->toContain('data-shell="wide"')->toContain('max-w-[480px]')->toContain('split:max-w-site')
        ->toMatch('/<header class="[^"]*\bhidden split:block\b[^"]*"[^>]*data-site-header/')
        ->and(substr_count($html, 'data-site-header'))->toBe(1);

    $html = $this->get(route('booking.pay', $b->access_token))->assertOk()->getContent();
    expect($html)->toContain('data-shell="wide"')->toContain('max-w-[480px]')
        ->toMatch('/<header class="[^"]*\bhidden split:block\b[^"]*"[^>]*data-site-header/')
        ->and(substr_count($html, 'data-site-header'))->toBe(1);
});

it('ขั้น 1: กล่องสรุปค่าค้นหาและรอบที่เลือกอยู่คอลัมน์ขวา (element เดียว ไม่ render ซ้ำ) ปุ่ม submit มีตัวเดียว', function () {
    $c = Livewire::withQueryParams(['adults' => '2'])->test(Wizard::class)->set('outDate', '2026-12-06')->set('retDate', '2026-12-07');
    $html = $c->html();

    expect(substr_count($html, 'data-search-summary'))->toBe(1)
        ->and(substr_count($html, 'data-edit-search'))->toBe(1)
        ->and(substr_count($html, 'data-selected-trips'))->toBe(1)
        ->and(substr_count($html, 'data-wizard-nav'))->toBe(1)
        ->and(substr_count($html, 'type="submit"'))->toBe(1)
        ->and(preg_match_all('/<form\b/', $html))->toBe(1);
    // ลำดับ DOM: เนื้อหาซ้าย → คอลัมน์ขวา (สรุป → รอบที่เลือก → ปุ่มนำทาง) ปุ่มนำทางยังอยู่ในฟอร์ม
    $pos = fn ($s) => strpos($html, $s);
    expect($pos('data-wizard-main'))->toBeLessThan($pos('data-wizard-aside'))
        ->and($pos('data-wizard-aside'))->toBeLessThan($pos('data-search-summary'))
        ->and($pos('data-search-summary'))->toBeLessThan($pos('data-selected-trips'))
        ->and($pos('data-selected-trips'))->toBeLessThan($pos('data-wizard-nav'))
        ->and($pos('data-wizard-nav'))->toBeLessThan($pos('</form>'));
    // มือถือ: กล่องสรุปขึ้นบนสุดด้วย order-first, รอบที่เลือกซ่อน, ปุ่มนำทาง fixed · split: สองคอลัมน์
    expect($html)->toMatch('/<div class="order-first split:order-none">\s*(<!--.*?-->\s*)*<div[^>]*data-search-summary/')
        ->toMatch('/<section class="hidden [^"]*split:block"[^>]*data-selected-trips/')
        ->toMatch('/<div class="[^"]*split:static[^"]*fixed inset-x-0 bottom-0 [^"]*" data-wizard-nav/')
        ->toContain('split:grid split:grid-cols-[minmax(0,1fr)_280px]')->toContain('lg:grid-cols-[minmax(0,1fr)_360px]')->toContain('lg:sticky');

    // ยังไม่เลือกรอบ → "ยังไม่เลือก" · เลือกแล้ว → วันที่และเวลา ไม่มีราคา
    expect(substr_count($html, 'ยังไม่เลือก'))->toBe(2);
    $out = rspvOutTrip();
    $ret = rspvRetTrip();
    $html = $c->call('pickOutbound', $out->id)->call('pickReturn', $ret->id)->html();
    expect($html)->toContain('06/12/2026 · 11:00 → '.$out->arrives_at->format('H:i'))
        ->toContain('07/12/2026 · 13:00 → '.$ret->arrives_at->format('H:i'))
        ->not->toContain('ยังไม่เลือก')->not->toContain('data-total');
});

it('เที่ยวเดียว: กล่องรอบที่เลือกมีเฉพาะขาไป', function () {
    $html = Livewire::withQueryParams(['adults' => '1'])->test(Wizard::class)->set('tripType', 'oneway')->set('outDate', '2026-12-06')->html();

    expect($html)->toContain('data-selected-trip="out"')->not->toContain('data-selected-trip="ret"');
});

it('ขั้น 2: ฟอร์มซ้าย + สรุปค่าค้นหา/รอบที่เลือกขวา (ซ่อนบนมือถือ ไม่มีปุ่มแก้ไขกลับหน้าแรก) submit ตัวเดียว ไม่มีกรอบ 480 กลางจอ', function () {
    $html = Livewire::withQueryParams(['adults' => '2'])->test(Wizard::class)->set('tripType', 'oneway')
        ->set('outDate', '2026-12-06')->call('pickOutbound', rspvOutTrip()->id)->call('next')->assertSet('step', 2)->html();

    expect(substr_count($html, 'type="submit"'))->toBe(1)
        ->and(substr_count($html, 'data-search-summary'))->toBe(1)
        ->and(substr_count($html, 'data-selected-trips'))->toBe(1)
        ->and($html)->not->toContain('data-edit-search')->not->toContain('split:max-w-[480px]')->not->toContain('data-total')
        ->toContain('split:grid split:grid-cols-[minmax(0,1fr)_280px]')->toContain('lg:grid-cols-[minmax(0,1fr)_360px]')
        ->toMatch('/<div class="hidden split:block">\s*(<!--.*?-->\s*)*<div[^>]*data-search-summary/')
        // ขั้น 2 (R2b): ไม่ติดล่างบนมือถือ แถบปุ่มอยู่ท้ายฟอร์ม · ปุ่มย้อนกลับพอดีตัวอักษร ปุ่มหลักยืดเต็มที่เหลือ
        ->toMatch('/<div class="[^"]*split:static[^"]*\bstatic max-split:mt-7" data-wizard-nav/')->not->toMatch('/<div class="[^"]*\bfixed\b[^"]*" data-wizard-nav/')
        ->toContain('flex-none max-split:!min-h-11')->toContain('flex-1 max-split:!min-h-11');
    $pos = fn ($x) => strpos($html, $x);
    expect($pos('data-booker-form'))->toBeLessThan($pos('data-wizard-aside'))
        ->and($pos('data-wizard-aside'))->toBeLessThan($pos('data-search-summary'))
        ->and($pos('data-selected-trips'))->toBeLessThan($pos('data-wizard-nav'))
        ->and($pos('data-wizard-nav'))->toBeLessThan($pos('</form>'));
});

it('ขั้น 3: เนื้อหาซ้าย · ตัวนับเวลา + ราคา/ยอดรวม + ปุ่มชำระเงินขวา อย่างละตัวเดียว มือถือเรียงด้วย order เหมือนเดิม', function () {
    $html = Livewire::withQueryParams(['adults' => '2'])->test(Wizard::class)->set('tripType', 'oneway')
        ->set('outDate', '2026-12-06')->call('pickOutbound', rspvOutTrip()->id)->call('next')
        ->set('contactName', 'สมชาย ใจดี')->set('contactPhone', '081-234-5678')->set('emergencyPhone', '089-765-4321')
        ->set('contactEmail', 'somchai@example.com')->set('arrivalBy', 'car')->set('dropoffPlace', 'บ้านริมหาด')
        ->call('next')->assertSet('step', 3)->html();

    expect(substr_count($html, 'data-total='))->toBe(1)
        ->and(substr_count($html, 'role="timer"'))->toBe(1)
        ->and(substr_count($html, 'wire:key="nav-pay"'))->toBe(1)
        ->and(preg_match_all('/>\s*ชำระเงิน\s*<\/button>/u', $html))->toBe(1)
        ->and(substr_count($html, 'type="submit"'))->toBe(0)
        ->and(substr_count($html, 'data-search-summary'))->toBe(0)
        ->and($html)->toContain('flex flex-col gap-5 pb-28')
        // ขั้น 3 (R2b): แถบติดล่างบรรทัดเดียว ปุ่มย้อนกลับพอดีตัวอักษร ปุ่มชำระเงินยืดเต็มที่เหลือ
        ->toMatch('/<div class="[^"]*split:static[^"]*fixed inset-x-0 bottom-0 [^"]*" data-wizard-nav/')
        ->toContain('flex-none max-split:!min-h-11')->toContain('flex-1 max-split:!min-h-11')->toContain('split:grid split:grid-cols-[minmax(0,1fr)_280px]');
    // DOM: ซ้าย (เที่ยวเรือ ผู้จอง ผู้โดยสาร ที่พัก กันที่นั่ง) → ขวา (ตัวนับเวลา → ราคา/ยอดรวม → ปุ่มชำระเงิน)
    $pos = fn ($x) => strpos($html, $x);
    expect($pos('data-wizard-main'))->toBeLessThan($pos('sum-trips'))
        ->and($pos('data-hold-notice'))->toBeLessThan($pos('data-wizard-aside'))
        ->and($pos('data-wizard-aside'))->toBeLessThan($pos('role="timer"'))
        ->and($pos('role="timer"'))->toBeLessThan($pos('data-total='))
        ->and($pos('data-total='))->toBeLessThan($pos('wire:key="nav-pay"'));
    // มือถือ: order 1..8 ตามลำดับเดิม (ตัวนับเวลา 2 · ราคา 6) ทุกตัวคืนค่าเป็น order-none ตั้งแต่ split
    // ตัวนับเวลา: กล่องนอกสุดของ x-ui.countdown ได้ order-2 (ตัวแรกที่มี order-2 อยู่ก่อน role="timer" อยู่ในกล่องเดียวกัน ระยะไม่เกิน 2000 ตัวอักษร)
    $o2 = strpos($html, 'order-2 split:order-none');
    expect($o2)->toBeLessThan($pos('role="timer"'))->and($pos('role="timer"') - $o2)->toBeLessThan(2000);
    expect($html)->toMatch('/aria-labelledby="sum-trips" class="order-3 split:order-none"/')
        ->toMatch('/aria-labelledby="sum-booker" class="order-4 split:order-none"/')
        ->toMatch('/aria-labelledby="sum-pax" class="order-5 split:order-none"/')
        ->toMatch('/aria-labelledby="sum-price" class="order-6 split:order-none"/')
        ->toMatch('/aria-labelledby="sum-stay" class="order-7 split:order-none"/')
        ->toMatch('/class="[^"]*order-8 split:order-none[^"]*"[^>]*data-hold-notice|data-hold-notice[^>]*class="[^"]*order-8 split:order-none/');
});

it('ขั้น 4 ชำระเงิน: ขวา = ยอด/สรุปขา + ตัวนับเวลา · ซ้าย = 3 การ์ด · ตารางธนาคาร 3 คอลัมน์จำกัดกว้าง · มือถือ order เดิม', function () {
    config(['services.omise.secret_key' => 'skey_test_notarealkey0000', 'services.omise.public_key' => 'pkey_test_notarealkey0000', 'services.omise.webhook_secret' => '']);
    $this->app->instance(\App\Payments\PaymentGateway::class, new \Tests\Support\FakePaymentGateway);
    $b = app(BookingService::class)->create(['outbound_trip_id' => rspvOutTrip()->id, 'passengers' => 2, 'contact_name' => 'ทดสอบ',
        'contact_phone' => '0812345678', 'contact_email' => 'rs@example.test', 'idempotency_key' => bin2hex(random_bytes(8))]);

    $html = $this->get(route('booking.pay', $b->access_token))->assertOk()->getContent();
    $pos = fn ($x) => strpos($html, $x);
    expect($pos('data-pay-aside'))->toBeLessThan($pos('data-pay-head'))
        ->and($pos('data-pay-head'))->toBeLessThan($pos('role="timer"'))
        ->and($pos('role="timer"'))->toBeLessThan($pos('data-pay-main'))
        ->and($pos('data-pay-main'))->toBeLessThan($pos('data-pay-methods'))
        ->and(substr_count($html, 'data-amount'))->toBe(1)
        ->and(substr_count($html, 'role="timer"'))->toBe(1)
        ->and($html)->toContain('split:grid split:grid-cols-[minmax(0,1fr)_280px]')
        ->toContain('class="grid grid-cols-3 gap-2 split:max-w-[30rem]" data-bank-grid')
        ->toContain('data-pay-head class="order-1 split:order-none')
        ->toMatch('/class="order-6 split:order-none space-y-4" data-pay-methods/')
        ->toMatch('/<section data-contact-line class="order-7 split:order-none split:col-start-1"|<section[^>]*class="order-7 split:order-none split:col-start-1"[^>]*data-contact-line|data-contact-line[^>]*order-7/');
});

it('popover-sheet: ค่าเริ่มต้นชิดซ้ายทุกขนาดเหมือนเดิม · end-tablet ชิดขวาเฉพาะ md ถึงก่อน lg (กล่องผู้โดยสารหน้าแรกไม่ล้นขอบที่ 768)', function () {
    $start = Blade::render('<div x-data="{ open: false }"><x-ui.popover-sheet label="ก">x</x-ui.popover-sheet></div>');
    expect($start)->toContain('md:left-0')->not->toContain('md:right-0')->not->toContain('lg:left-0');

    $end = Blade::render('<div x-data="{ open: false }"><x-ui.popover-sheet label="ก" align="end-tablet">x</x-ui.popover-sheet></div>');
    expect($end)->toContain('md:right-0 lg:right-auto lg:left-0')->not->toMatch('/\smd:left-0/')->not->toContain('align=');

    // หน้าแรกใช้ end-tablet เฉพาะกล่องผู้โดยสาร (ปฏิทินยังเป็นค่าเริ่มต้น)
    $home = file_get_contents(resource_path('views/livewire/home.blade.php'));
    expect(substr_count($home, 'align="end-tablet"'))->toBe(1)
        ->and($home)->toMatch('/<x-ui\.popover-sheet label="เลือกจำนวนผู้โดยสาร"[^>]*align="end-tablet"/');
});

// ---- R3a: จัดหน้าเล็ก (ชื่อท่าเรือ, "ไป-กลับ", หัวขั้น, คอลัมน์ขวาขั้น 3) ----

it('port_name: ตัดบรรทัดได้หลัง "ท่าเรือ" เท่านั้น ชื่อสถานที่ห่อ nowrap ข้อความเดิมครบ และ escape ปลอดภัย', function () {
    $html = (string) port_name('ท่าเรือแหลมศอก');
    expect($html)->toBe('ท่าเรือ<wbr><span class="whitespace-nowrap">แหลมศอก</span>')
        ->and(strip_tags($html))->toBe('ท่าเรือแหลมศอก');

    // ไม่ขึ้นต้นด้วย "ท่าเรือ" → ห่อทั้งชื่อ · ชื่อว่าง/มีแต่คำนำหน้า ไม่พัง · อักขระพิเศษถูก escape
    expect((string) port_name('เกาะกูด'))->toBe('<span class="whitespace-nowrap">เกาะกูด</span>')
        ->and((string) port_name('ท่าเรือ'))->toBe('<span class="whitespace-nowrap">ท่าเรือ</span>')
        ->and((string) port_name(null))->toBe('<span class="whitespace-nowrap"></span>')
        ->and((string) port_name('ท่าเรือ<b>x</b>'))->toContain('&lt;b&gt;')->not->toContain('<b>');
});

it('ชื่อท่าเรือในแถบเส้นทาง กล่องสรุปขั้น 1-2 และสรุปขั้น 3 ใช้ port_name · "ไป-กลับ" ห่อ nowrap ข้อความเดิมครบ', function () {
    $c = Livewire::withQueryParams(['adults' => '2'])->test(Wizard::class)->set('outDate', '2026-12-06')->set('retDate', '2026-12-07');
    $html = $c->html();

    expect($html)->toContain('ท่าเรือ<wbr><span class="whitespace-nowrap">เกาะกูด</span>')
        ->toContain('ท่าเรือ<wbr><span class="whitespace-nowrap">ตราด</span>')
        ->toContain('<span class="whitespace-nowrap">ไป-กลับ</span>');
    $c->assertSeeText('ท่าเรือตราด → ท่าเรือเกาะกูด')->assertSeeText('ไป-กลับ');

    // ขั้น 2: กล่องสรุปฝั่งขวายังมี "ไป-กลับ" ใน nowrap
    $c->call('pickOutbound', rspvOutTrip()->id)->call('pickReturn', rspvRetTrip()->id)->call('next')->assertSet('step', 2);
    expect($c->html())->toContain('<span class="whitespace-nowrap">ไป-กลับ</span>');

    // ขั้น 3 (แถว sum-trips): ชื่อท่าครบ อ่านได้เป็นข้อความเดียวต่อขา
    $c->set('contactName', 'สมชาย ใจดี')->set('contactPhone', '081-234-5678')->set('emergencyPhone', '089-765-4321')
        ->set('contactEmail', 'somchai@example.com')->set('arrivalBy', 'car')->set('dropoffPlace', 'บ้านริมหาด')
        ->call('next')->assertSet('step', 3)
        ->assertSeeText('ท่าเรือตราด → ท่าเรือเกาะกูด')->assertSeeText('ท่าเรือเกาะกูด → ท่าเรือตราด');
    expect($c->html())->toContain('ท่าเรือ<wbr><span class="whitespace-nowrap">เกาะกูด</span>');
});

it('step-header: หัวข้อ h1 ลดเป็น text-lg บนมือถือ (ต่ำกว่า split) เพื่อให้หัวขั้น 3 บรรทัดเดียวที่ 360', function () {
    $html = Blade::render('<x-ui.step-header :step="3" :total="4" title="ตรวจสอบข้อมูลการจอง" />');
    expect($html)->toContain('<h1 class="min-w-0 flex-1 text-title max-split:text-lg">ตรวจสอบข้อมูลการจอง</h1>');
});

it('คอลัมน์ขวา (data-wizard-aside) ไม่มีแถบเลื่อนซ้อน: ไม่มี max-h/overflow-y-auto · sticky เฉพาะ lg บนจอสูง', function () {
    $html = Livewire::withQueryParams(['adults' => '2'])->test(Wizard::class)->set('outDate', '2026-12-06')->html();
    preg_match('/<div class="([^"]*)" data-wizard-aside/', $html, $m);

    expect($m[1] ?? '')->not->toBe('')
        ->not->toContain('overflow-y-auto')->not->toContain('max-h-')
        ->toContain('[@media(min-height:50rem)]:lg:sticky')->toContain('[@media(min-height:50rem)]:lg:top-20');
    // lg:sticky เปล่า (ไม่ผูกความสูงจอ) ต้องไม่เหลือ
    expect($m[1])->not->toMatch('/(^|\s)lg:sticky/');
});

// ---- R3b: หน้าสถานะการจอง (/booking/{token}) เปลือก wide + สองคอลัมน์เฉพาะตอนมีฟอร์มแนบสลิป ----

/** การจองทดสอบตามสถานะ ผ่าน BookingService ตัวจริง (refund = ยืนยันแล้ว + รายการชำระออนไลน์ซ้ำที่ต้องคืนเงิน) */
function rspvBooking(string $state): \App\Models\Booking
{
    Storage::fake('local');
    $svc = app(BookingService::class);
    $owner = \App\Models\User::where('email', 'owner@demo.test')->firstOrFail();
    $b = $svc->create(['outbound_trip_id' => rspvOutTrip()->id, 'passengers' => 2, 'contact_name' => 'ทดสอบ '.$state,
        'contact_phone' => '0812345678', 'contact_email' => 'rs@example.test', 'idempotency_key' => bin2hex(random_bytes(8))]);
    $slip = fn () => $svc->submitPayment($b->fresh(), (int) $b->total_amount, now()->subMinute(), \Illuminate\Http\UploadedFile::fake()->image('slip.png'));
    $refundRow = fn (string $reason) => \App\Models\OnlinePayment::create(['booking_id' => $b->id, 'method' => 'promptpay', 'charge_id' => 'chrg_test_'.bin2hex(random_bytes(4)),
        'ref_id' => 'r'.bin2hex(random_bytes(6)), 'return_token' => bin2hex(random_bytes(8)), 'amount_satang' => 100, 'currency' => 'THB',
        'status' => 'refund_required', 'refund_reason' => $reason, 'refund_required_at' => now()]);

    match ($state) {
        'pending' => null,
        'submitted' => $slip(),
        'rejected' => [$slip(), $svc->requestNewEvidence($b->fresh(), $owner, 'ยอดไม่ตรง')],
        'confirmed' => [$slip(), $svc->confirm($b->fresh(), $owner)],
        'cancelled' => $svc->cancel($b->fresh(), $owner, 'ทดสอบ'),
        'expired' => [\App\Models\Booking::whereKey($b->id)->update(['expires_at' => now()->subSecond()]), $svc->release($b->fresh(), 'expired')],
        'refund' => [$slip(), $svc->confirm($b->fresh(), $owner), $refundRow('duplicate')],
        'pending-refund' => $refundRow('mismatch'),
    };

    return $b->fresh();
}

it('หน้าสถานะ: header เว็บไซต์ตัวเดียว เมนู "ตรวจสอบการจอง / แจ้งโอนเงิน" ถูกเลือก · split ขึ้นไปโลโก้ในแถบของหน้าซ่อน ลิงก์ "ค้นหาการจองอื่น" ยังอยู่ · poll เดิม', function () {
    $html = $this->get(route('booking.show', rspvBooking('pending')->access_token))->assertOk()->getContent();

    expect(substr_count($html, 'data-site-header'))->toBe(1)
        ->and($html)->toMatch('/aria-current="page"\s+class="[^"]*text-primary[^"]*">ตรวจสอบการจอง \/ แจ้งโอนเงิน</')
        ->toMatch('/<header class="[^"]*split:justify-end split:px-6">\s*<a href="[^"]*" class="[^"]*\bsplit:hidden\b/')
        ->toContain('>ค้นหาการจองอื่น</a>')
        ->toContain('wire:poll.15s')
        // ไม่ผูกกับ md: (จุดเปลี่ยน split ตั้งที่เดียวใน @theme)
        ->and(file_get_contents(resource_path('views/livewire/booking-status.blade.php')))->not->toContain('md:');
});

it('หน้าสถานะ รอโอน/แนบสลิป: สองคอลัมน์ตั้งแต่ split · DOM A → ขวา (เส้นตาย + ตั๋ว) → B (ชำระ/โอน/ฟอร์ม) · sticky เฉพาะจอสูง ไม่มีแถบเลื่อนซ้อน', function () {
    $html = $this->get(route('booking.show', rspvBooking('pending')->access_token))->assertOk()->getContent();
    $pos = fn ($x) => strpos($html, $x);

    expect($html)->toContain('data-status-layout="split"')
        ->toContain('split:grid split:grid-cols-[minmax(0,1fr)_300px] split:grid-rows-[auto_1fr]')
        ->toContain('lg:grid-cols-[minmax(0,1fr)_360px]')
        ->toMatch('/class="space-y-4 split:col-start-1 split:row-start-1" data-status-main/')
        ->toMatch('/class="space-y-4 split:col-start-2 split:row-span-2 split:row-start-1 \[@media\(min-height:50rem\)\]:lg:sticky \[@media\(min-height:50rem\)\]:lg:top-20" data-status-aside/')
        ->toMatch('/class="space-y-4 split:col-start-1 split:row-start-2" data-status-rest/')
        ->not->toContain('split:max-w-2xl');
    preg_match('/<div class="([^"]*)" data-status-aside/', $html, $m);
    expect($m[1])->not->toContain('overflow-y-auto')->not->toContain('max-h-')->not->toMatch('/(^|\s)lg:sticky/');

    // ลำดับ DOM เดิมของเนื้อหา: หัวเรื่อง → ความคืบหน้า → เส้นตาย → ตั๋ว → ชำระออนไลน์/โอน → ฟอร์ม → ติดต่อ → กลับหน้าแรก
    expect($pos('data-status-main'))->toBeLessThan($pos('data-progress-current'))
        ->and($pos('data-progress-current'))->toBeLessThan($pos('data-status-aside'))
        ->and($pos('data-status-aside'))->toBeLessThan($pos('data-deadline='))
        ->and($pos('data-deadline='))->toBeLessThan($pos('aria-label="ตั๋วการจอง"'))
        ->and($pos('aria-label="ตั๋วการจอง"'))->toBeLessThan($pos('data-status-rest'))
        ->and($pos('data-status-rest'))->toBeLessThan($pos('id="pay"'))
        ->and($pos('id="pay"'))->toBeLessThan($pos('data-contact-line'))
        ->and($pos('data-contact-line'))->toBeLessThan($pos('>กลับหน้าแรก<'));
    // มือถือ: เรียงด้วย flex-col ตาม DOM ไม่มี order
    expect($html)->toContain('flex flex-1 flex-col gap-4 px-4 py-5')->not->toMatch('/data-status-(main|aside|rest)[^>]*order-|order-\d[^"]*"[^>]*data-status-/');
});

it('หน้าสถานะทุกสถานะ: element ที่ E2E หามีจำนวนเท่าเดิม (ไม่ render ซ้ำ) และเลือกโครงสองคอลัมน์เฉพาะตอนมีฟอร์มแนบสลิป', function (string $state, array $expect) {
    $b = rspvBooking($state);
    $html = $this->get(route('booking.show', $b->access_token))->assertOk()->getContent();

    $counts = [
        'deadline' => substr_count($html, 'data-deadline='),
        'timer' => preg_match_all('/data-deadline="\d+">.*?role="timer"/s', $html),
        'slip' => substr_count($html, 'id="slip"'),
        'pay' => substr_count($html, 'id="pay"'),
        'ticket' => substr_count($html, 'aria-label="ตั๋วการจอง"'),
        'progress' => substr_count($html, 'data-progress-current='),
        'submit' => preg_match_all('/>\s*ส่งสลิปแจ้งโอน\s*</u', $html),
        'siteHeader' => substr_count($html, 'data-site-header'),
        'main' => substr_count($html, 'data-status-main'), 'aside' => substr_count($html, 'data-status-aside'), 'rest' => substr_count($html, 'data-status-rest'),
    ];
    expect($counts)->toBe(['deadline' => $expect[0], 'timer' => $expect[0], 'slip' => $expect[1], 'pay' => $expect[1], 'ticket' => 1,
        'progress' => $expect[2], 'submit' => $expect[1], 'siteHeader' => 1, 'main' => 1, 'aside' => 1, 'rest' => 1]);

    $layout = $expect[3];
    expect($html)->toContain('data-status-layout="'.$layout.'"');
    if ($layout === 'single') {
        expect($html)->toContain('split:mx-auto split:w-full split:max-w-2xl split:px-6')->not->toContain('split:grid-cols-[minmax(0,1fr)_300px]')
            ->not->toContain('split:row-span-2');
    }
    // ข้อความที่ E2E อ่านจาก innerText ยังอยู่ครบ
    expect($html)->toContain('สถานะการจอง: '.$b->booking_status_label)->toContain('การชำระเงิน: '.$b->payment_status_label);
    if ($state === 'submitted') {
        expect($html)->toContain('เรารับสลิปแล้ว');
    }
})->with([
    // [เส้นตาย(+ตัวนับ), ฟอร์มแนบสลิป(#slip/#pay/ปุ่ม), แถบความคืบหน้า, โครง]
    'รอโอน' => ['pending', [1, 1, 1, 'split']],
    'แจ้งโอนแล้ว รอตรวจ' => ['submitted', [0, 0, 1, 'single']],
    'ขอหลักฐานใหม่ (ฟอร์มกลับมา)' => ['rejected', [1, 1, 1, 'split']],
    'ยืนยันแล้ว' => ['confirmed', [0, 0, 1, 'single']],
    'ยกเลิก' => ['cancelled', [0, 0, 0, 'single']],
    'หมดเวลา' => ['expired', [0, 0, 0, 'single']],
    'ยืนยันแล้ว + ต้องคืนเงินรายการซ้ำ' => ['refund', [0, 0, 1, 'single']],
    'รอโอน + มีรายการต้องคืนเงิน (เงื่อนไขเดียวกับหน้าชำระเงิน)' => ['pending-refund', [1, 1, 1, 'single']],
]);

// ---- R3c: หน้าลิงก์กลับหมดอายุ · header เมนูบรรทัดเดียว · เมนูที่เลือกของหน้า app · ชื่อท่าในตั๋ว · footer หน้าสถานะ ----

it('หน้าลิงก์กลับจากธนาคารหมดอายุ: เปลือก wide + เมนู "ตรวจสอบการจอง" ถูกเลือก · การ์ด max-w-xl · โลโก้ของหน้าซ่อนตั้งแต่ split · ข้อความและปุ่มเดิมครบ', function () {
    $b = rspvBooking('pending');
    \App\Models\OnlinePayment::create(['booking_id' => $b->id, 'method' => 'promptpay', 'ref_id' => 'r'.bin2hex(random_bytes(6)), 'return_token' => $tok = str_repeat('a1B2', 10),
        'amount_satang' => 100, 'currency' => 'THB', 'status' => 'expired', 'created_at' => now()->subHours(25), 'updated_at' => now()->subHours(25)]);

    $html = $this->get(route('payment.return', $tok))->assertOk()->getContent();

    expect($html)->toContain('data-shell="wide"')->toContain('split:max-w-site')->toContain('max-w-[480px]')
        ->and(substr_count($html, 'data-site-header'))->toBe(1)
        ->and($html)->toMatch('/<header class="[^"]*\bhidden split:block\b[^"]*"[^>]*data-site-header/')
        ->toMatch('/aria-current="page"\s+class="[^"]*text-primary[^"]*">ตรวจสอบการจอง \/ แจ้งโอนเงิน</')
        // การ์ดกลางจอ: ต่ำกว่า split ยังเป็นเต็มจอเดิม (min-h-dvh/px-4/py-8) · โลโก้ของหน้า split:hidden
        ->toContain('flex min-h-dvh flex-col justify-center gap-4 px-4 py-8 split:mx-auto')->toContain('split:max-w-xl')
        ->toMatch('/<a href="[^"]*" class="flex items-center gap-2 split:hidden" aria-label="เรือไปเกาะ กลับหน้าแรก">/')
        ->toContain('data-return-expired')->toContain('ตรวจสถานะการจองจากอีเมล')->toContain('ลิงก์กลับจากแอปธนาคารนี้ใช้ได้ช่วงสั้นๆ')
        ->and(substr_count($html, 'data-return-expired'))->toBe(1)
        ->and(file_get_contents(resource_path('views/payment-return-expired.blade.php')))->not->toContain('md:');
});

it('site-header: เมนูทุกข้อ whitespace-nowrap (ไม่ตัดบรรทัดในคำ) · ช่องไฟ gap-3 ช่วง split ถึงก่อน lg แล้ว gap-6 ตั้งแต่ lg · มีตัวเดียว ข้อความเมนูเดิมครบ', function () {
    $html = Blade::render('<x-site-header active="reserve" />');

    // R4a: nav มี id/aria-label/:class ของ Alpine เพิ่ม → จับ class ของ <nav> ตัวเดียวโดยไม่ล็อกลำดับ attribute (เงื่อนไขเดิมไม่เปลี่ยน)
    preg_match('/<nav\b[^>]*\sclass="([^"]*)"/', $html, $nav);
    expect($nav[1] ?? '')->toContain('gap-3')->toContain('lg:gap-6')->not->toMatch('/(^|\s)gap-6/')
        ->and(substr_count($html, 'data-site-header'))->toBe(1);

    // เมนูเดสก์ท็อป 5 ข้อ (ใน nav แรก) ทุกข้อมี whitespace-nowrap
    $desktop = explode('</nav>', $html)[0];
    preg_match_all('/<a href="[^"]*"[^>]*class="([^"]*)">([^<]+)<\/a>/', $desktop, $items, PREG_SET_ORDER);
    $menu = array_values(array_filter($items, fn ($m) => $m[2] !== 'เรือไปเกาะ'));
    expect(array_column($menu, 2))->toBe(['หน้าแรก', 'จองตั๋ว', 'ตารางเรือ', 'ข่าวสารและบทความ', 'ตรวจสอบการจอง / แจ้งโอนเงิน']);
    foreach ($menu as $m) {
        expect($m[1])->toContain('whitespace-nowrap');
    }
    // ข้อที่เลือกอยู่ยังเน้นเหมือนเดิม
    expect($html)->toMatch('/aria-current="page"\s+class="[^"]*whitespace-nowrap[^"]*text-primary[^"]*">จองตั๋ว</');
});

it('layouts/app: หน้าแรกเลือก "หน้าแรก" (aria-current) · หน้าตรวจสอบการจองเลือก "ตรวจสอบการจอง / แจ้งโอนเงิน" ไม่ใช่ "หน้าแรก" · มี aria-current เดียวในเมนูเดสก์ท็อป', function () {
    $home = $this->get(route('home'))->assertOk()->getContent();
    expect(substr_count($home, 'aria-current="page"'))->toBe(1)
        // R4b: header มาจาก x-site-header → ตรวจคลาสสำคัญของข้อที่เลือก (สีหลัก + เส้นใต้ตั้งแต่ split) และ hover แทนสตริงตรงตัว
        ->and($home)->toMatch('/aria-current="page"\s+class="[^"]*\btext-primary\b[^"]*\bsplit:border-b-2 split:border-primary split:pb-1\b[^"]*">หน้าแรก</')
        ->toMatch('/<a href="[^"]*"[^>]*\sclass="[^"]*\bhover:text-primary\b[^"]*">ตรวจสอบการจอง \/ แจ้งโอนเงิน<\/a>/');

    $lookup = $this->get(route('booking.lookup'))->assertOk()->getContent();
    expect(substr_count($lookup, 'aria-current="page"'))->toBe(1)
        ->and($lookup)->toMatch('/aria-current="page"\s+class="[^"]*\btext-primary\b[^"]*\bsplit:border-b-2 split:border-primary split:pb-1\b[^"]*">ตรวจสอบการจอง \/ แจ้งโอนเงิน</')
        ->toMatch('/<a href="[^"]*"[^>]*\sclass="[^"]*\bhover:text-primary\b[^"]*">หน้าแรก<\/a>/')
        ->not->toMatch('/aria-current="page"[^>]*>หน้าแรก</');
});

it('ตั๋ว (booking-ticket): ชื่อท่าใช้ port_name ตัดบรรทัดได้หลัง "ท่าเรือ" เท่านั้น ข้อความชื่อท่าเดิมครบ', function () {
    $b = rspvBooking('confirmed');
    $html = $this->get(route('booking.show', $b->access_token))->assertOk()->getContent();

    $origin = $b->legs->first()->trip->route->origin->name;
    $dest = $b->legs->first()->trip->route->destination->name;
    expect($html)->toContain((string) port_name($origin))->toContain((string) port_name($dest))
        ->toContain('<p class="text-sm leading-snug">'.port_name($origin).'</p>')
        ->toContain('<p class="text-sm leading-snug">'.port_name($dest).'</p>');
    $this->get(route('booking.show', $b->access_token))->assertSeeText($origin)->assertSeeText($dest);
});

it('หน้าสถานะ: ลิงก์ "สำหรับเจ้าหน้าที่" อยู่ในแถว data-footer-legal (คอนเทนเนอร์ max-w-6xl px-4) · ไป /login เดิม · มี 1 ครั้ง', function () {
    $html = $this->get(route('booking.show', rspvBooking('confirmed')->access_token))->assertOk()->getContent();

    expect($html)->toContain('data-footer-legal')
        ->and(substr_count($html, 'data-footer-legal'))->toBe(1)
        ->and($html)->toMatch('/data-footer-legal>\s*<p>© 2026 เรือไปเกาะ<\/p>\s*<a class="underline hover:text-slate-600" href="'.preg_quote(route('login'), '/').'">สำหรับเจ้าหน้าที่<\/a>/')
        ->and(substr_count($html, 'สำหรับเจ้าหน้าที่'))->toBe(1)
        ->and(file_get_contents(resource_path('views/components/site-footer-legal.blade.php')))->toContain('mx-auto flex max-w-6xl')->not->toContain('md:');
});

// ---- R4a/R4b: site-header ตัวเดียว nav เดียว + แฮมเบอร์เกอร์ต่ำกว่า split (768px) ----

it('site-header: nav เดียว (id site-nav) ลิงก์เมนูละตัวเดียวใน DOM ไม่มีชุด dropdown ซ้ำ · ตอนปิดเป็น hidden ตั้งแต่ split เป็น flex', function () {
    $html = Blade::render('<x-site-header active="lookup" />');

    expect(substr_count($html, '<nav'))->toBe(1)
        ->and(substr_count($html, 'data-site-header'))->toBe(1)
        ->and($html)->toMatch('/<nav id="site-nav" aria-label="เมนูเว็บไซต์" class="hidden [^"]*\bsplit:flex\b[^"]*"/')
        ->not->toContain('x-show')->not->toContain('x-cloak');
    foreach ([route('home'), route('reserve'), route('home').'#schedule', route('home').'#ports', route('booking.lookup')] as $href) {
        // โลโก้ใช้ href หน้าแรกอีกหนึ่งตัว จึงนับเฉพาะลิงก์ใน nav
        $nav = substr($html, strpos($html, '<nav'));
        expect(substr_count($nav, 'href="'.$href.'"'))->toBe(1);
    }
    expect(substr_count($html, 'aria-current="page"'))->toBe(1)
        ->and($html)->toMatch('/aria-current="page"\s+class="whitespace-nowrap text-primary split:border-b-2 split:border-primary split:pb-1">ตรวจสอบการจอง \/ แจ้งโอนเงิน</');
});

it('site-header: ปุ่มแฮมเบอร์เกอร์ type=button + aria-label "เมนู" + aria-controls ตรงกับ id ของ nav + aria-expanded="false" (Alpine สลับ) + split:hidden · Esc/คลิกนอก/เลือกลิงก์ปิดเมนู', function () {
    $html = Blade::render('<x-site-header />');

    preg_match('/<button ([^>]*)>/', $html, $btn);
    expect($btn[1] ?? '')->toContain('type="button"')->toContain('class="split:hidden"')->toContain('aria-label="เมนู"')
        ->toContain('aria-controls="site-nav"')->toContain('aria-expanded="false"')->toContain(':aria-expanded="open.toString()"')
        ->toContain('x-ref="menuBtn"')->toContain('@click="open = !open"')
        ->and($html)->toContain('id="site-nav"')
        ->toContain('@click.outside="open = false"')->toContain('@keydown.escape.window="if (open) { open = false; $refs.menuBtn.focus() }"')
        ->and(substr_count($html, '@click="open = false"'))->toBe(5)
        // ลำดับ Tab: โลโก้ → ปุ่ม → ลิงก์เมนู
        ->and(strpos($html, 'เรือไปเกาะ</span>'))->toBeLessThan(strpos($html, '<button'))
        ->and(strpos($html, '<button'))->toBeLessThan(strpos($html, '<nav'));
});

it('site-header: prop container ค่าเริ่มต้น max-w-site ส่งค่าอื่นได้ · ไม่มี md: ในไฟล์ · หน้าเปลือก wide ยัง hidden split:block + max-w-site', function () {
    expect(Blade::render('<x-site-header />'))->toContain('class="mx-auto flex max-w-site flex-wrap items-center justify-between px-4 py-3"')
        ->and(Blade::render('<x-site-header container="max-w-6xl" />'))->toContain('class="mx-auto flex max-w-6xl flex-wrap items-center justify-between px-4 py-3"')
        ->and(file_get_contents(resource_path('views/components/site-header.blade.php')))->not->toContain('md:');

    $html = $this->get(route('booking.show', rspvBooking('pending')->access_token))->assertOk()->getContent();
    expect(substr_count($html, 'data-site-header'))->toBe(1)
        ->and(substr_count($html, 'id="site-nav"'))->toBe(1)
        ->and($html)->toMatch('/<header class="[^"]*\bhidden split:block\b[^"]*"\s+data-site-header/')
        ->toContain('mx-auto flex max-w-site flex-wrap');
});

it('R4b: หน้าแรกและหน้าตรวจสอบการจองใช้ x-site-header ตัวเดียว (container max-w-6xl) · nav เดียว ลิงก์ละตัว · aria-current ตัวเดียว · เมนูเต็มตั้งแต่ split ไม่มีแฮมเบอร์เกอร์', function (string $route, string $current) {
    $html = $this->get(route($route))->assertOk()->getContent();

    expect(substr_count($html, 'data-site-header'))->toBe(1)
        ->and(substr_count($html, '<header'))->toBe(1)
        ->and(substr_count($html, 'id="site-nav"'))->toBe(1)
        ->and(substr_count($html, 'aria-controls="site-nav"'))->toBe(1)
        ->and(substr_count($html, 'aria-current="page"'))->toBe(1)
        ->and($html)->toContain('class="mx-auto flex max-w-6xl flex-wrap items-center justify-between px-4 py-3"')
        ->not->toContain('mx-auto flex max-w-site flex-wrap')
        // หน้า app ไม่ซ่อน header (ไม่มี hidden split:block แบบหน้า wide)
        ->toMatch('/<header class="sticky top-0 z-30 border-b border-slate-200 bg-white\/95 backdrop-blur"\s+data-site-header/')
        ->toMatch('/<nav id="site-nav" aria-label="เมนูเว็บไซต์" class="hidden gap-3 text-sm font-semibold split:flex lg:gap-6"/')
        ->toMatch('/<button type="button" class="split:hidden"[^>]*aria-expanded="false"/')
        ->toMatch('/aria-current="page"\s+class="[^"]*">'.preg_quote($current, '/').'</')
        ;
    $nav = substr($html, strpos($html, '<nav id="site-nav"'), strpos($html, '</nav>', strpos($html, '<nav id="site-nav"')) - strpos($html, '<nav id="site-nav"'));
    expect(preg_match_all('/<a href=/', $nav))->toBe(5);

    // site-header ไม่เหลือจุดตัด lg สำหรับแฮมเบอร์เกอร์/การแสดง nav (lg ใช้แค่ช่องไฟ gap-6)
    $src = file_get_contents(resource_path('views/components/site-header.blade.php'));
    expect($src)->not->toContain('lg:hidden')->not->toContain('lg:flex ')->not->toContain('max-lg:')->not->toContain('md:')
        ->and(file_get_contents(resource_path('views/layouts/app.blade.php')))->toContain('<x-site-header :active="$active" container="max-w-6xl" />')
        ->not->toContain('<nav');
})->with([
    'หน้าแรก' => ['home', 'หน้าแรก'],
    'ตรวจสอบการจอง' => ['booking.lookup', 'ตรวจสอบการจอง / แจ้งโอนเงิน'],
]);
