<?php

use App\Livewire\Reserve\Wizard;
use App\Models\Booking;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * W1: ขั้นเลือกรอบ (/reserve) แสดงรอบขากลับทันทีโดยไม่ต้องเลือกขาไปก่อน
 * ข้อมูลจาก DatabaseSeeder บน SQLite :memory: เวลาไทย 5 ธ.ค. 2026 09:00 น.
 * ตราด → เกาะกูด 11:00 ถึงเกาะ 12:10 · เกาะกูด → ตราด 10:00 / 13:00 / 16:00
 */
beforeEach(function () {
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok'));
    $this->seed(DatabaseSeeder::class);
});

function w1Route(string $from, string $to): Route
{
    return Route::where('origin_port_id', Port::where('name', $from)->value('id'))
        ->where('destination_port_id', Port::where('name', $to)->value('id'))->firstOrFail();
}

function w1Trip(string $from, string $to, string $at): Trip
{
    return Trip::where('route_id', w1Route($from, $to)->id)->where('departs_at', $at.':00')->firstOrFail();
}

function w1Out(string $at = '2026-12-06 11:00'): Trip
{
    return w1Trip('ท่าเรือตราด', 'ท่าเรือเกาะกูด', $at);
}

function w1Ret(string $at): Trip
{
    return w1Trip('ท่าเรือเกาะกูด', 'ท่าเรือตราด', $at);
}

/** ไป-กลับ ตราด ↔ เกาะกูด วันที่ 6 ธ.ค. ทั้งสองขา ยังไม่เลือกรอบ */
function w1Wizard()
{
    return Livewire::withQueryParams(['adults' => '2'])->test(Wizard::class)
        ->set('outDate', '2026-12-06')->set('retDate', '2026-12-06')->assertSet('step', 1);
}

function w1Call($c, string $method): mixed
{
    return (fn () => $this->{$method}())->call($c->instance());
}

/** state ของปุ่มรอบขากลับ (ตามลำดับ) จาก HTML ที่ render */
function w1RetStates($c): array
{
    $html = $c->html();
    $ret = substr($html, strpos($html, 'data-section="return"'));
    preg_match_all('/data-state="(\w+)"/', $ret, $m);

    return $m[1];
}

it('ไป-กลับ ยังไม่เลือกขาไป: เห็นรอบขากลับครบตามฐานข้อมูลทันที และกดเลือกได้ทุกรอบที่ยังว่าง', function () {
    $count = Trip::where('route_id', w1Route('ท่าเรือเกาะกูด', 'ท่าเรือตราด')->id)->where('status', 'open')
        ->whereDate('departs_at', '2026-12-06')->count();
    expect($count)->toBe(3);

    $c = w1Wizard()->assertSet('outTripId', null)
        ->assertDontSeeHtml('data-return-hint')
        ->assertSee("รอบเรือขากลับ ({$count} รอบต่อวัน)")
        ->assertDontSee('ออกก่อนเรือขาไปถึง');
    expect(w1RetStates($c))->toBe(['default', 'default', 'default']);
    expect(w1InOrder($c, ['data-section="return"', '10:00', '13:00', '16:00']))->toBeTrue();

    $c->call('pickReturn', w1Ret('2026-12-06 10:00')->id)->assertHasNoErrors()
        ->assertSet('retTripId', w1Ret('2026-12-06 10:00')->id);
    expect(w1RetStates($c))->toBe(['selected', 'default', 'default']);
});

it('เลือกขากลับก่อน แล้วเลือกขาไปที่ชน: ขากลับถูกล้างและเห็นเหตุผลเดิมในกล่องสีส้มบนหน้า เลือกใหม่แล้วกล่องหาย', function () {
    $c = w1Wizard()->call('pickReturn', w1Ret('2026-12-06 10:00')->id)->assertHasNoErrors()
        ->call('pickOutbound', w1Out()->id)->assertHasNoErrors()
        ->assertSet('outTripId', w1Out()->id)->assertSet('retTripId', null);

    $reason = 'รอบขากลับเดิม (10:00 น.) ออกก่อนเรือขาไปรอบใหม่ถึงเกาะ กรุณาเลือกรอบขากลับใหม่';
    expect($c->get('retResetReason'))->toBe($reason);
    $c->assertSeeHtml('data-ret-reset')->assertSee($reason);
    expect(preg_match('/<div role="alert" data-variant="warning"[^>]*data-ret-reset/', $c->html()))->toBe(1);

    // กดถัดไปโดยไม่เลือกใหม่: เหตุผลเดิมคือ error ของขากลับ แสดงในกล่องสีส้มกล่องเดียว (ไม่ซ้ำกล่องแดง) และเป็นเป้าเลื่อนหา
    $c->call('next')->assertSet('step', 1)->assertHasErrors(['retTripId'])->assertDispatched('scroll-to-error');
    expect($c->errors()->first('retTripId'))->toBe($reason)
        ->and(w1ErrorBoxes($c))->toBe([$reason])
        ->and(substr_count($c->html(), $reason))->toBe(1)
        ->and(preg_match('/data-variant="warning"[^>]*data-ret-reset[^>]*data-field-error/', $c->html()))->toBe(1);

    $c->call('pickReturn', w1Ret('2026-12-06 13:00')->id)->assertHasNoErrors()
        ->assertSet('retResetReason', null)->assertDontSeeHtml('data-ret-reset')
        ->call('next')->assertHasNoErrors()->assertSet('step', 2);
});

it('เลือกขาไปแล้ว วันเดียวกัน: รอบกลับที่ชนยังแสดง เลือกไม่ได้ พร้อมเวลาเรือขาไปถึงจริง และเรียก pickReturn ตรงก็ถูกปฏิเสธ', function () {
    $c = w1Wizard()->call('pickOutbound', w1Out()->id);

    $c->assertSee('รอบเรือขากลับ (3 รอบต่อวัน)')->assertSeeHtml('ออกก่อนเรือขาไปถึง <span class="whitespace-nowrap">(12:10)</span>');
    expect(w1RetStates($c))->toBe(['full', 'default', 'default']);

    $c->call('pickReturn', w1Ret('2026-12-06 10:00')->id)
        ->assertHasErrors(['retTripId'])->assertSee('รอบกลับต้องออกหลังเรือขาไปถึงเกาะ')->assertSet('retTripId', null);
});

it('เซิร์ฟเวอร์กันรอบกลับที่ชนโดยไม่พึ่ง UI: ตั้ง retTripId ตรงไม่ได้ และตารางเปลี่ยนจนชนแล้วกดถัดไป ไม่ผ่านและล้างค่า', function () {
    $c = w1Wizard()->call('pickOutbound', w1Out()->id);
    expect(fn () => $c->set('retTripId', w1Ret('2026-12-06 10:00')->id))->toThrow(CannotUpdateLockedPropertyException::class);
    $c->assertSet('retTripId', null);

    // เลือกรอบกลับ 13:00 ไว้ แล้วเรือขาไปถูกเลื่อนเวลาถึงเป็น 13:30 ระหว่างรอ: กดถัดไปต้องตรวจชนซ้ำ
    $c->call('pickReturn', w1Ret('2026-12-06 13:00')->id)->assertHasNoErrors();
    w1Out()->update(['arrives_at' => '2026-12-06 13:30:00']);
    $c->call('next')->assertHasErrors(['retTripId'])->assertSet('step', 1)->assertSet('retTripId', null)
        ->assertSee('รอบกลับต้องออกหลังเรือขาไปถึงเกาะ')->assertDispatched('scroll-to-error');
});

it('เลือกขากลับอย่างเดียวแล้วกดถัดไป: แจ้งให้เลือกขาไป เลื่อนหน้าไปหา error และอยู่ขั้นเดิม', function () {
    $c = w1Wizard()->call('pickReturn', w1Ret('2026-12-06 13:00')->id)->call('next')
        ->assertSet('step', 1)->assertHasErrors(['outTripId'])->assertHasNoErrors(['retTripId'])
        ->assertSee('กรุณาเลือกรอบเรือขาไป')->assertDispatched('scroll-to-error')
        ->assertSet('retTripId', w1Ret('2026-12-06 13:00')->id);
    expect(w1ErrorBoxes($c))->toBe(['กรุณาเลือกรอบเรือขาไป']);
});

it('ไม่เลือกทั้งสองขาแล้วกดถัดไป: แจ้ง error ทั้งสองขา (ขาไปก่อนในหน้า) และเลื่อนหน้าไปหา error', function () {
    $c = w1Wizard()->call('next')->assertSet('step', 1)
        ->assertHasErrors(['outTripId', 'retTripId'])
        ->assertDispatched('scroll-to-error');
    expect(w1ErrorBoxes($c))->toBe(['กรุณาเลือกรอบเรือขาไป', 'กรุณาเลือกรอบเรือขากลับ']);

    // เลือกขาไปแล้ว ขาดแค่ขากลับ: error เดียวที่ขากลับ
    $c->call('pickOutbound', w1Out()->id)->call('next')->assertSet('step', 1)
        ->assertHasNoErrors(['outTripId'])->assertHasErrors(['retTripId'])->assertDispatched('scroll-to-error');
    expect(w1ErrorBoxes($c))->toBe(['กรุณาเลือกรอบเรือขากลับ']);
});

it('เที่ยวเดียว: ไม่มีส่วนขากลับ และไม่ query รอบขากลับเลย', function () {
    $retRoute = w1Route('ท่าเรือเกาะกูด', 'ท่าเรือตราด');
    $c = w1Wizard()->set('tripType', 'oneway');

    $sql = [];
    DB::listen(function ($q) use (&$sql) { $sql[] = [$q->sql, $q->bindings]; });
    $c->call('$refresh');
    $c->assertDontSeeHtml('data-section="return"')->assertDontSee('รอบเรือขากลับ')->assertViewHas('retSlots', fn ($s) => $s->isEmpty());

    $retTripQueries = array_filter($sql, fn ($q) => str_contains($q[0], '"trips"') && in_array($retRoute->id, $q[1], true));
    expect($retTripQueries)->toBe([]);
});

it('fingerprint เวลาถือที่นั่ง และนับถอยหลังไม่เปลี่ยน: เลือกขากลับก่อนหรือหลังขาไปได้ผลเท่ากัน', function () {
    $out = w1Out();
    $ret = w1Ret('2026-12-06 13:00');
    $booker = fn ($c) => $c->call('next')->assertSet('step', 2)
        ->set('contactName', 'สมชาย ใจดี')->set('contactPhone', '081-234-5678')->set('emergencyPhone', '089-765-4321')
        ->set('contactEmail', 'somchai@example.com')->set('arrivalBy', 'car')->set('dropoffPlace', 'บ้านริมหาด')
        ->call('next')->assertHasNoErrors()->assertSet('step', 3);

    $outFirst = w1Wizard()->call('pickOutbound', $out->id)->call('pickReturn', $ret->id);
    $retFirst = w1Wizard()->call('pickReturn', $ret->id)->call('pickOutbound', $out->id);
    expect(w1Call($retFirst, 'fingerprint'))->toBe(w1Call($outFirst, 'fingerprint'));

    $booker($outFirst);
    $booker($retFirst);
    expect($retFirst->get('confirmedHash'))->toBe($outFirst->get('confirmedHash'))
        ->and(w1Call($retFirst, 'fingerprint'))->toBe(w1Call($outFirst, 'fingerprint'));

    // นับถอยหลังหน้าสรุป: ยังเป็น payment_window_minutes (5 นาที) เริ่มตอนเข้าหน้าสรุป
    $retFirst->assertSet('summaryStartedAt', now()->getTimestamp())->assertSeeHtml('data-seconds="300"');

    // ถือที่นั่ง: ยังเป็น hold_minutes (60 นาที) เริ่มตอนกดชำระเงิน
    expect(config('ferry.hold_minutes'))->toBe(60);
    $retFirst->call('pay');
    $b = Booking::sole();
    expect($b->trip_type)->toBe('round')->and($b->legs)->toHaveCount(2)
        ->and($b->expires_at->equalTo(now()->addMinutes(60)))->toBeTrue();
});

it('render ขั้นเลือกรอบไม่มี N+1: จำนวน query ไม่ขึ้นกับจำนวนรอบขากลับของวันนั้น', function () {
    $count = function ($c) {
        $c->call('$refresh'); // อุ่นเครื่อง (cache/expire throttle)
        $n = 0;
        DB::listen(function () use (&$n) { $n++; });
        $c->call('$refresh');
        DB::flushQueryLog();

        return $n;
    };
    $before = $count(w1Wizard()->call('pickOutbound', w1Out()->id));

    // เพิ่มรอบขากลับอีก 5 รอบในวันเดียวกัน (3 → 8)
    $base = w1Ret('2026-12-06 16:00');
    foreach ([17, 18, 19, 20, 21] as $h) {
        $base->replicate()->fill([
            'departs_at' => "2026-12-06 {$h}:00:00", 'arrives_at' => "2026-12-06 {$h}:50:00",
        ])->save();
    }
    $c = w1Wizard()->call('pickOutbound', w1Out()->id)->assertSee('รอบเรือขากลับ (8 รอบต่อวัน)');
    expect($count($c))->toBe($before);
});

/** ข้อความในกล่อง error ที่ตัวเลื่อนหา (data-field-error) ตามลำดับในหน้า */
function w1ErrorBoxes($c): array
{
    preg_match_all('/<div[^>]*\sdata-field-error[\s>=][^>]*>.*?<div>(.*?)<\/div>/s', $c->html(), $m);

    return array_map(fn ($t) => trim(strip_tags($t)), $m[1]);
}

/** ข้อความ (ไทย) ปรากฏตามลำดับใน HTML ที่ render */
function w1InOrder($c, array $texts): bool
{
    $html = $c->html();
    $at = 0;
    foreach ($texts as $t) {
        if (($p = strpos($html, $t, $at)) === false) {
            return false;
        }
        $at = $p + strlen($t);
    }

    return true;
}
