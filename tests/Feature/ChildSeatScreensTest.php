<?php

use App\Livewire\Home;
use App\Livewire\Reserve\Wizard;
use App\Mail\BookingReceivedMail;
use App\Models\Booking;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Services\BookingService;
use App\Support\FerrySettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * ระยะ C3: หน้าจอและข้อความของกฎเด็กเล็ก (ช่องติ๊กซื้อที่นั่งหน้าแรก, buy ส่งต่อ /reserve, สรุป/อีเมล/LINE)
 * ค่าเริ่มต้น อายุเริ่มเก็บเงิน 5 ข้อมูลจาก DatabaseSeeder เวลาไทย 5 ธ.ค. 2026 09:00 น.
 */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

function c3Route(): Route
{
    return Route::where('origin_port_id', Port::where('name', 'ท่าเรือตราด')->value('id'))
        ->where('destination_port_id', Port::where('name', 'ท่าเรือเกาะกูด')->value('id'))->firstOrFail();
}

function c3Trip(): Trip
{
    return Trip::where('route_id', c3Route()->id)->where('departs_at', '2026-12-06 11:00:00')->firstOrFail();
}

function c3Query(array $extra = []): array
{
    $r = c3Route();

    return array_merge(['origin' => (string) $r->origin_port_id, 'dest' => (string) $r->destination_port_id, 'type' => 'oneway',
        'date' => '2026-12-06', 'adults' => '1', 'children' => '2', 'ages' => '1,3'], $extra);
}

/** หน้าแรกพร้อมผู้ใหญ่/เด็กตามที่ระบุ (เที่ยวเดียว) */
function c3Home(int $adults, array $ages)
{
    $c = Livewire::test(Home::class)->set('tripType', 'oneway')->set('adults', $adults);
    foreach ($ages as $age) {
        $c->call('addChild');
    }
    foreach ($ages as $i => $age) {
        $c->set("childAges.$i", (string) $age);
    }

    return $c;
}

function c3Buys(string $html): array
{
    preg_match_all('/data-buy-seat="(\w+)"/', $html, $m);

    return $m[1];
}

function c3Book(int $pax, array $ages, array $buy = []): Booking
{
    return app(BookingService::class)->create([
        'outbound_trip_id' => c3Trip()->id, 'passengers' => $pax, 'child_ages' => $ages, 'child_buy' => $buy,
        'contact_name' => 'ผู้จอง C3', 'contact_phone' => '0810000000', 'contact_email' => 'c3@example.test',
        'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

// ---------- หน้าแรก ----------

it('ช่องติ๊กซื้อที่นั่งมีเฉพาะเด็กที่อายุต่ำกว่าเกณฑ์ ไม่มีสำหรับเด็กที่จ่ายราคาเด็กตามอายุ', function () {
    expect(c3Buys(c3Home(2, [3, 8])->html()))->toBe(['lap']);
    expect(c3Buys(c3Home(2, [8, 11])->html()))->toBe([]);
    // ยังไม่เลือกอายุ: ยังไม่ทราบว่าเป็นเด็กเล็กหรือไม่ จึงไม่แสดง
    expect(c3Buys(Livewire::test(Home::class)->call('addChild')->html()))->toBe([]);

    // เปลี่ยนเกณฑ์เป็น 3: เด็ก 3 ขวบจ่ายราคาเด็กตามอายุแล้ว ไม่มีช่องติ๊ก
    FerrySettings::setChildChargeStartAge(3);
    expect(c3Buys(c3Home(2, [3, 2])->html()))->toBe(['lap'])->and(c3Buys(c3Home(2, [3])->html()))->toBe([]);
});

it('C5: เด็กเล็กเกินจำนวนผู้ใหญ่ ไม่ติ๊กอัตโนมัติ ไม่มีช่องล็อก ไม่มีข้อความผู้ใหญ่ 1 ดูแลได้ 1', function () {
    $c = c3Home(1, [1, 3]);

    expect(c3Buys($c->html()))->toBe(['lap', 'lap']);
    $c->assertDontSee('ผู้ใหญ่ 1 คนดูแลเด็กเล็กได้ 1 คน')->assertDontSeeHtml('data-care-hint');
    // ทุกช่องเป็นช่องธรรมดาผูกกับ state ไม่มี checked disabled
    expect($c->html())->not->toMatch('/<input type="checkbox"[^>]*disabled/')
        ->and(substr_count($c->html(), 'childBuy.'))->toBe(2);

    // ติ๊กคนแรกเอง: คนที่เหลือยังนั่งตัก
    $c->set('childBuy.0', true);
    expect(c3Buys($c->html()))->toBe(['bought', 'lap']);
    $c->assertDontSeeHtml('data-care-hint');

    // เพิ่มผู้ใหญ่ ไม่มีส่วนที่เกิน
    expect(c3Buys(c3Home(2, [1, 3])->html()))->toBe(['lap', 'lap']);
});

it('buy ส่งต่อถึง /reserve เฉพาะที่ลูกค้าติ๊กเอง และ "0" ไม่หาย', function () {
    // ไม่ติ๊ก (ผู้ใหญ่ 1 เด็ก 1,3): ไม่ส่ง buy
    $url = c3Home(1, [1, 3])->call('search')->effects['redirect'] ?? '';
    expect($url)->toContain('ages=1%2C3')->not->toContain('buy=');

    // ติ๊กเด็กคนแรก (index 0) และคนที่สอง
    $url = c3Home(2, [1, 3])->set('childBuy.0', true)->call('search')->effects['redirect'];
    expect($url)->toContain('buy=0')->not->toContain('buy=0%2C1');
    $url = c3Home(2, [1, 3])->set('childBuy.0', true)->set('childBuy.1', true)->call('search')->effects['redirect'];
    expect($url)->toContain('buy=0%2C1');

    // ติ๊กแล้วเปลี่ยนอายุให้ถึงเกณฑ์ ธงนั้นไม่ถูกส่ง
    $url = c3Home(2, [1, 3])->set('childBuy.0', true)->set('childAges.0', '8')->call('search')->effects['redirect'];
    expect($url)->not->toContain('buy=');
});

it('กดแก้ไขย้อนกลับหน้าแรก: ค่า buy ยังอยู่ และ wizard ใช้ buy จากหน้าแรก', function () {
    $home = Livewire::withQueryParams(c3Query(['adults' => '2', 'buy' => '1']))->test(Home::class);
    expect(c3Buys($home->html()))->toBe(['lap', 'bought']);
    $home->assertSet('childBuy', [1 => true]);

    // wizard (ลิงก์ "แก้ไข" ในหน้าสรุปส่ง buy กลับ)
    $w = Livewire::withQueryParams(c3Query(['adults' => '2', 'buy' => '1']))->test(Wizard::class);
    $w->assertSet('childBuy', [1]);
    $edit = (fn () => $this->searchUrl($this->outboundRoute()))->call($w->instance());
    expect($edit)->toContain('buy=1');
});

it('ข้อความใต้แถวผู้โดยสารเปลี่ยนตามอายุเริ่มเก็บเงิน ไม่เขียนตัวเลขตายตัว', function () {
    Livewire::test(Home::class)->assertSee('เด็ก 0–4 ปี ฟรี นั่งกับผู้ปกครอง หรือซื้อที่นั่งราคาเด็กได้');

    FerrySettings::setChildChargeStartAge(3);
    Livewire::test(Home::class)->assertSee('เด็ก 0–2 ปี ฟรี นั่งกับผู้ปกครอง หรือซื้อที่นั่งราคาเด็กได้')
        ->assertDontSee('0–4 ปี ฟรี');

    FerrySettings::setChildChargeStartAge(1);
    Livewire::test(Home::class)->assertSee('เด็ก 0 ปี ฟรี นั่งกับผู้ปกครอง');

    // เกณฑ์ 0 = ไม่มีเด็กฟรี ไม่แสดงข้อความ
    FerrySettings::setChildChargeStartAge(0);
    Livewire::test(Home::class)->assertDontSeeHtml('data-child-rule');
});

// ---------- หน้าสรุป อีเมล LINE ----------

function c3Summary(array $query)
{
    $c = Livewire::withQueryParams($query)->test(Wizard::class)->set('outDate', '2026-12-06')
        ->call('pickOutbound', c3Trip()->id)->call('next')->assertHasNoErrors()->assertSet('step', 2);
    foreach (['contactName' => 'สมชาย ใจดี', 'contactPhone' => '0812345678', 'emergencyPhone' => '0898765432', 'contactEmail' => 'somchai@example.com', 'arrivalBy' => 'car', 'pet' => 'no'] as $f => $v) {
        $c->set($f, $v);
    }

    return $c->call('next')->assertHasNoErrors()->assertSet('step', 3);
}

it('หน้าสรุปแยกบรรทัดเด็กเล็กฟรีกับเด็กเล็กซื้อที่นั่ง และบอกจำนวนที่นั่งเมื่อไม่เท่าจำนวนคน', function () {
    // ผู้ใหญ่ 1 เด็กเล็ก 1,3 ไม่ติ๊ก (C5): ฟรีทั้งคู่ คน 3 ใช้ 1 ที่นั่ง
    c3Summary(c3Query())
        ->assertDontSee('เด็กเล็กซื้อที่นั่ง')->assertSee('เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง) 2 × 0 = 0 บาท')
        ->assertSee('ผู้โดยสาร 3 คน')->assertSee('(ใช้ 1 ที่นั่ง)');

    // ผู้ใหญ่ 1 เด็กเล็ก 1,3 ติ๊กคน 3 ขวบ: คน 3 ใช้ 2 ที่นั่ง
    c3Summary(c3Query(['buy' => '1']))
        ->assertSee('เด็กเล็กซื้อที่นั่ง (ราคาเด็ก) 1 ×')->assertSee('เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง) 1 × 0 = 0 บาท')
        ->assertSee('ผู้โดยสาร 3 คน')->assertSee('(ใช้ 2 ที่นั่ง)');

    // ผู้ใหญ่ 2 เด็ก 1: นั่งตักทั้งหมด ใช้ 2 ที่นั่ง
    c3Summary(c3Query(['adults' => '2', 'children' => '1', 'ages' => '2']))
        ->assertDontSee('เด็กเล็กซื้อที่นั่ง')->assertSee('เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง) 1 × 0 = 0 บาท')->assertSee('(ใช้ 2 ที่นั่ง)');

    // จำนวนคนเท่าที่นั่ง (ไม่มีเด็กเล็กนั่งตัก): ไม่แสดง "ใช้ ... ที่นั่ง"
    c3Summary(c3Query(['adults' => '2', 'children' => '1', 'ages' => '8']))
        ->assertDontSeeHtml('data-seats-used')->assertDontSee('เด็กเล็ก');

    // ติ๊กซื้อที่นั่งเอง
    c3Summary(c3Query(['adults' => '2', 'buy' => '0']))
        ->assertSee('เด็กเล็กซื้อที่นั่ง (ราคาเด็ก) 1 ×')->assertSee('เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง) 1 × 0 = 0 บาท')->assertSee('(ใช้ 3 ที่นั่ง)');
});

it('อีเมลและหน้าสถานะการจองแสดงบรรทัดเด็กเล็กและจำนวนที่นั่งถูกต้อง', function () {
    $price = (int) c3Trip()->price;
    $b = c3Book(3, [1, 3], [1]); // ผู้ใหญ่ 1 + เด็กเล็ก 2 (ติ๊กซื้อที่นั่งให้ 3 ขวบ)

    expect($b->legs->first()->priceLines())->toBe([
        ['label' => 'ผู้ใหญ่', 'count' => 1, 'unit' => $price, 'amount' => $price],
        ['label' => 'เด็กเล็กซื้อที่นั่ง (ราคาเด็ก)', 'count' => 1, 'unit' => (int) (c3Route()->child_price ?? $price), 'amount' => (int) (c3Route()->child_price ?? $price)],
        ['label' => 'เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง)', 'count' => 1, 'unit' => 0, 'amount' => 0],
    ]);

    $html = (new BookingReceivedMail($b->fresh(['legs.trip.route.origin', 'legs.trip.route.destination'])))->render();
    expect($html)->toContain('เด็กเล็กซื้อที่นั่ง (ราคาเด็ก) 1 ×')->toContain('เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง) 1 × 0 = 0 บาท')
        ->toContain('ผู้โดยสาร 3 คน (ใช้ 2 ที่นั่ง)');

    $this->get(route('booking.show', $b->access_token))->assertOk()
        ->assertSee('เด็กเล็กซื้อที่นั่ง (ราคาเด็ก) 1 ×')->assertSee('ผู้โดยสาร 3 คน (ใช้ 2 ที่นั่ง)');

    // ไม่มีเด็กเล็ก: ไม่มีบรรทัดเด็กเล็ก และไม่บอกจำนวนที่นั่ง
    $plain = c3Book(2, [8]);
    $html = (new BookingReceivedMail($plain->fresh(['legs.trip.route.origin', 'legs.trip.route.destination'])))->render();
    expect($html)->toContain('ผู้โดยสาร 2 คน')->not->toContain('ที่นั่ง)')->not->toContain('เด็กเล็ก');
});

it('ข้อความ LINE แยกบรรทัดเด็กเล็กและบอกจำนวนที่นั่งเมื่อต่างจากจำนวนคน', function () {
    $msg = app(BookingService::class)->lineMessage(c3Book(3, [1, 3], [1]));
    expect($msg)->toContain('จำนวน: 3 คน (ใช้ 2 ที่นั่ง)')
        ->toContain('เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง): 1 คน')->toContain('เด็กเล็กซื้อที่นั่ง (ราคาเด็ก): 1 คน');

    // C5 ไม่ติ๊ก: เด็กเล็กฟรีทั้งคู่ ใช้ 1 ที่นั่ง
    $msg = app(BookingService::class)->lineMessage(c3Book(3, [1, 3]));
    expect($msg)->toContain('จำนวน: 3 คน (ใช้ 1 ที่นั่ง)')->toContain('เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง): 2 คน')->not->toContain('เด็กเล็กซื้อที่นั่ง');

    $msg = app(BookingService::class)->lineMessage(c3Book(2, [8]));
    expect($msg)->toContain('จำนวน: 2 คน')->not->toContain('ที่นั่ง')->not->toContain('เด็กเล็ก');
});

it('การจองเก่า (ไม่มี child_seats) แสดงข้อความเดิม ไม่มีบรรทัดเด็กเล็กซื้อที่นั่ง', function () {
    $b = c3Book(3, [1, 3]);
    $b->update(['child_seats' => null, 'child_charge_start_age' => null]);
    $leg = $b->legs->first();
    $leg->update(['passengers' => 3]);

    $b = $b->fresh('legs');
    expect(collect($b->legs->first()->priceLines())->pluck('label')->all())->toContain('เด็กเล็ก (ฟรี)')->not->toContain('เด็กเล็กซื้อที่นั่ง (ราคาเด็ก)')
        ->and($b->passengerSummary())->toBe('ผู้โดยสาร 3 คน');
});
