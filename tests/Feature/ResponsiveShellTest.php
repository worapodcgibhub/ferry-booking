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

it('หน้าอื่นที่ใช้เปลือกเดียวกัน (ชำระเงิน สถานะ) ยังเป็นกรอบ 480px เดิม ไม่มี header เว็บไซต์ (ยังไม่อยู่ใน R1)', function () {
    $b = app(BookingService::class)->create(['outbound_trip_id' => rspvOutTrip()->id, 'passengers' => 1, 'contact_name' => 'ทดสอบ',
        'contact_phone' => '0812345678', 'contact_email' => 'rs@example.test', 'idempotency_key' => bin2hex(random_bytes(8))]);

    foreach ([route('booking.show', $b->access_token), route('booking.pay', $b->access_token)] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        expect($html)->toContain('max-w-[480px]')->not->toContain('data-shell="wide"')->not->toContain('data-site-header')->not->toContain('split:');
    }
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
        ->toMatch('/class="fixed inset-x-0 bottom-0 [^"]*split:static[^"]*" data-wizard-nav/')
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

it('ขั้น 2 และ 3: ยังเป็นกรอบ 480px (R2) ปุ่ม submit / data-total / ปุ่มชำระเงิน มีตัวเดียว ไม่มีกล่องสรุปขวา', function () {
    $c = Livewire::withQueryParams(['adults' => '2'])->test(Wizard::class)->set('tripType', 'oneway')
        ->set('outDate', '2026-12-06')->call('pickOutbound', rspvOutTrip()->id)->call('next')->assertSet('step', 2);
    $html = $c->html();
    expect(substr_count($html, 'type="submit"'))->toBe(1)
        ->and($html)->toContain('split:max-w-[480px]')->not->toContain('data-selected-trips')->not->toContain('split:grid')
        ->toMatch('/class="fixed inset-x-0 bottom-0 [^"]*max-w-\[480px\][^"]*" data-wizard-nav/');

    $html = $c->set('contactName', 'สมชาย ใจดี')->set('contactPhone', '081-234-5678')->set('emergencyPhone', '089-765-4321')
        ->set('contactEmail', 'somchai@example.com')->set('arrivalBy', 'car')->set('dropoffPlace', 'บ้านริมหาด')
        ->call('next')->assertSet('step', 3)->html();
    expect(substr_count($html, 'data-total='))->toBe(1)
        ->and(substr_count($html, 'wire:key="nav-pay"'))->toBe(1)
        ->and(preg_match_all('/>\s*ชำระเงิน\s*<\/button>/u', $html))->toBe(1)
        ->and(substr_count($html, 'data-search-summary'))->toBe(0)
        ->and($html)->not->toContain('split:grid');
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
