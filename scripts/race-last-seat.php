<?php

/**
 * ทดสอบการแย่งที่นั่งแบบหลายโปรเซสพร้อมกัน (ต้องใช้ MariaDB/MySQL จริง — SQLite ในหน่วยความจำใช้ข้ามโปรเซสไม่ได้)
 *
 * สถานการณ์ (--scenario=single|roundtrip|mixed|refnew|refsame|dupkey|duppay|all, ค่าเริ่มต้น all):
 *   single     เที่ยวเดียวแย่งที่นั่งสุดท้าย 1 ที่ → สำเร็จ 1 รายการ ที่เหลือถูกปฏิเสธ
 *   roundtrip  (ก) ไป–กลับหลายรายการพร้อมกันบนรอบเรือชุดเดียวกัน ที่นั่งสุดท้ายของ "ขากลับ" (รอบคี่) หรือ "ขาไป" (รอบคู่)
 *              เหลือ 1 ที่ → สำเร็จ 1 รายการ และต้องไม่มีที่นั่งของอีกขาค้าง (ขาที่ไม่เต็มต้องมี seats_taken = 1 พอดี)
 *   mixed      (ข) งานผสมที่ล็อกรอบเรือสลับลำดับกัน: จองไป–กลับสุ่มคู่รอบ (id ของรอบขาไป/ขากลับสลับกันมากน้อยต่างกัน)
 *              + ยกเลิก + คืนที่นั่งรายการหมดเวลา พร้อมกัน → ต้องไม่ deadlock/error ที่ไม่คาดคิด,
 *              และหลังจบ seats_taken ของทุกรอบเรือต้องเท่ากับผลรวมที่นั่งของการจองที่ยังไม่ถูกคืน (ไม่เกินโควตา ไม่ติดลบ)
 *   refnew     เลขจอง (ก) ลบแถวตัวนับของวันก่อนยิง แล้วทุกโปรเซสจองพร้อมกันคนละรอบเรือ → สำเร็จครบ ไม่มี error
 *              เลข BK ไม่ซ้ำ และเรียงต่อกัน M+1..M+N (M = ลำดับสูงสุดของวันก่อนยิง)
 *   refsame    เลขจอง (ข) ทุกโปรเซสจองรอบเดียวกัน ที่นั่งพอแค่ 60% → สำเร็จเท่าที่นั่ง ที่เหลือถูกปฏิเสธ ไม่ขายเกิน
 *              เลขไม่ซ้ำและต่อกันไม่มีช่องว่าง (คำขอที่ถูกปฏิเสธย้อนเลขคืนพร้อมธุรกรรม)
 *   dupkey     คำขอซ้ำพร้อมกันด้วย idempotency key เดียวกัน (BookingService) รอบคี่ที่นั่งพอแค่การจองเดียว รอบคู่ที่นั่งเหลือเยอะ
 *              → ทุกโปรเซสได้การจองเลขเดียวกัน ไม่มีปฏิเสธ/error, การจองเดียว, กันที่นั่งครั้งเดียว
 *   duppay     กดชำระเงินซ้ำพร้อมกันจากหน้าสรุปของ Wizard (session เดียวกัน ข้อมูลเดียวกัน) เงื่อนไขที่นั่งเหมือน dupkey
 *              → ทุกโปรเซสถูกพาไปหน้าการจองเดียวกัน ไม่ถูกส่งไปเลือกรอบใหม่, การจองเดียว, กันที่นั่งครั้งเดียว
 *
 * วิธีรัน (ตัวอย่าง PowerShell — ดู README):
 *   $env:DB_CONNECTION='mariadb'; $env:DB_DATABASE='ferry_booking_test'; $env:DB_USERNAME='...'; $env:DB_PASSWORD='...'
 *   php scripts/race-last-seat.php --scenario=all --processes=8 --rounds=20
 *
 * ⚠ สคริปต์นี้ล้างตารางทั้งฐาน (migrate:fresh) จึงปฏิเสธการรันถ้าชื่อฐานข้อมูลไม่ลงท้ายด้วย "_test"
 * exit code: 0 = ผ่านทุกรอบ, 1 = มีรอบไม่ผ่าน, 2 = ไม่ได้รัน (ตั้งค่าไม่ปลอดภัย)
 */

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Exceptions\BookingException;
use App\Livewire\Reserve\Wizard;
use App\Models\Booking;
use App\Models\BookingLeg;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Models\User;
use App\Services\BookingReference;
use App\Services\BookingService;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

$opts = getopt('', ['child::', 'job:', 'processes::', 'rounds::', 'scenario::']);

/** Wizard ที่อยู่หน้าสรุปแล้ว ใช้ session id ร่วมกันทุกโปรเซส (เหมือนหลายแท็บ/กดซ้ำของลูกค้าคนเดียว) */
function summaryWizard(array $op): Wizard
{
    session()->setId($op['session']);
    $w = app('livewire')->new(Wizard::class);
    foreach ($op['state'] as $name => $value) {
        $w->{$name} = $value;
    }
    // เข้าหน้าสรุปด้วยเมธอดจริงของ Wizard (ตั้งเวลาเริ่ม ยอดที่แสดง และ hash ที่ยืนยัน)
    (fn () => $this->enterSummary())->call($w);

    return $w;
}

// =====================================================================================
// โหมดลูก: ทำรายการตามลำดับใน job หลังถึงเวลาเริ่มร่วม แล้วพิมพ์ผล JSON บรรทัดสุดท้าย
// =====================================================================================
if (isset($opts['child'])) {
    $job = json_decode(base64_decode($opts['job']), true);
    config(['mail.default' => 'array']); // สคริปต์นี้ไม่ส่งอีเมลจริงไม่ว่า .env ตั้งอะไรไว้
    // สถานการณ์ชำระเงินออนไลน์: gateway ปลอม (ไม่เรียก Omise จริง) ที่ตอบว่า charge เหล่านี้ "จ่ายสำเร็จแล้ว"
    if (! empty($job['charges'])) {
        $fake = new Tests\Support\FakePaymentGateway;
        foreach ($job['charges'] as $c) {
            $fake->charges[$c['id']] = new App\Payments\Charge($c['id'], 'successful', true, $c['amount'], 'THB', $c['metadata']);
        }
        app()->instance(App\Payments\PaymentGateway::class, $fake);
    }
    // กดจ่ายซ้ำ: เปิดหน้าสรุปให้เสร็จก่อนเวลาเริ่มร่วม (ตอนเริ่มจึงเหลือแค่ pay() ที่แข่งกัน)
    $wizards = [];
    foreach ($job['ops'] as $i => $op) {
        if ($op['type'] === 'pay') {
            $wizards[$i] = summaryWizard($op);
        }
    }
    $late = microtime(true) > $job['start'];
    while (microtime(true) < $job['start']) {
        usleep(200);
    }

    $rollbacks = 0;
    Event::listen(TransactionRolledBack::class, function () use (&$rollbacks) {
        $rollbacks++;
    });
    $svc = app(BookingService::class);
    $staff = User::find($job['staff']);
    $out = [];

    foreach ($job['ops'] as $i => $op) {
        $before = $rollbacks;
        $res = ['type' => $op['type']];
        try {
            switch ($op['type']) {
                case 'create':
                    $b = $svc->create([
                        'outbound_trip_id' => $op['out'], 'return_trip_id' => $op['ret'] ?? null, 'passengers' => $op['pax'],
                        'contact_name' => 'race', 'contact_phone' => '0811111111', 'contact_email' => 'race@example.test',
                        'idempotency_key' => $op['key'],
                    ]);
                    $res['r'] = 'OK';
                    $res['ref'] = $b->reference;
                    $res['late'] = $late;
                    break;
                case 'pay':
                    $w = $wizards[$i];
                    $w->pay();
                    $url = Livewire\store($w)->get('redirect');
                    $res['r'] = $url ? 'OK' : 'REJECT';
                    $res['url'] = $url;
                    $res['m'] = $url ? null : "step={$w->step} {$w->notice} {$w->summaryNotice} ".implode(' ', $w->getErrorBag()->all());
                    break;
                case 'cancel':
                    $svc->cancel(Booking::findOrFail($op['id']), $staff, 'race');
                    $res['r'] = 'OK';
                    break;
                case 'expire':
                    $res['r'] = 'OK';
                    $res['n'] = $svc->expireDue();
                    break;
                case 'sync': // polling / ปุ่มตรวจสอบ / reconcile
                    app(App\Services\PaymentConfirmer::class)->sync($op['pid']);
                    $res['r'] = 'OK';
                    break;
                case 'slip': // ลูกค้าแนบสลิปโอนพร้อมกับที่ระบบยืนยันด้วยการจ่ายออนไลน์ (ข้อ 1 ขั้น 10.1)
                    config(['filesystems.disks.local.root' => storage_path('framework/testing/race-slips')]);
                    $svc->submitPayment(Booking::findOrFail($op['bid']), (int) $op['amount'], now(), Illuminate\Http\UploadedFile::fake()->image('slip.png'));
                    $res['r'] = 'OK';
                    break;
                case 'return': // หน้ากลับจาก Omise (controller จริง)
                    $resp = app(Illuminate\Contracts\Http\Kernel::class)->handle(Illuminate\Http\Request::create('/pay/return/'.$op['token']));
                    $res['r'] = $resp->getStatusCode() === 302 ? 'OK' : 'ERROR';
                    $res['m'] = 'status '.$resp->getStatusCode();
                    break;
                case 'expire_throttled':
                    $res['r'] = 'OK';
                    $res['n'] = $svc->expireDueThrottled();
                    break;
            }
        } catch (BookingException) {
            $res['r'] = 'REJECT'; // ที่นั่งเต็ม/ทำรายการไม่ได้ตามกติกา (ปฏิเสธอย่างสุภาพ)
        } catch (Throwable $e) {
            $res['r'] = 'ERROR';
            $res['m'] = get_class($e).': '.str_replace(["\r", "\n"], ' ', substr($e->getMessage(), 0, 160));
        }
        // ธุรกรรมที่ rollback เกินที่คาด = มีการชนกันแล้ว retry (create ที่ถูกปฏิเสธมี rollback ปกติ 1 ครั้ง)
        $expected = ($op['type'] === 'create' && $res['r'] === 'REJECT') ? 1 : 0;
        $res['retries'] = max(0, ($rollbacks - $before) - $expected);
        $out[] = $res;
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE).PHP_EOL;
    exit(0);
}

// =====================================================================================
// โหมดหลัก
// =====================================================================================
$processes = max(2, (int) ($opts['processes'] ?? 8));
$rounds = max(1, (int) ($opts['rounds'] ?? 20));
$scenario = (string) ($opts['scenario'] ?? 'all');
$driver = DB::connection()->getDriverName();
$database = (string) DB::connection()->getDatabaseName();

if (! in_array($scenario, ['single', 'roundtrip', 'mixed', 'refnew', 'refsame', 'dupkey', 'duppay', 'expirenew', 'paidrace', 'paidlate', 'paidmulti', 'paidslip', 'paiddeparted', 'all'], true)) {
    fwrite(STDERR, "scenario ต้องเป็น single | roundtrip | mixed | refnew | refsame | dupkey | duppay | expirenew | paidrace | paidlate | paidmulti | paidslip | paiddeparted | all\n");
    exit(2);
}
if (app()->environment('production') || ! in_array($driver, ['mariadb', 'mysql'], true) || ! str_ends_with($database, '_test')) {
    fwrite(STDERR, "ปฏิเสธการรัน: ต้องใช้ MariaDB/MySQL ที่ชื่อฐานข้อมูลลงท้าย _test (ตอนนี้: {$driver} / {$database})\n"
        ."ตั้งค่าด้วย DB_CONNECTION, DB_DATABASE (เช่น ferry_booking_test), DB_USERNAME, DB_PASSWORD แล้วรันใหม่ — ดูหัวไฟล์\n");
    exit(2);
}

echo "ฐานข้อมูลทดสอบ: {$driver}/{$database} · โปรเซสต่อรอบ: {$processes} · จำนวนรอบ: {$rounds} · สถานการณ์: {$scenario}\n";
Artisan::call('migrate:fresh', ['--force' => true]);

$staff = User::create(['name' => 'race staff', 'email' => 'race-staff@example.test', 'password' => 'not-used-'.bin2hex(random_bytes(6)), 'role' => 'staff']);
$island = Island::create(['name' => 'เกาะทดสอบแข่งขัน', 'slug' => 'race']);
$portA = Port::create(['name' => 'ท่า A']);
$portB = Port::create(['name' => 'ท่า B', 'island_id' => $island->id]);
$r1 = Route::create(['origin_port_id' => $portA->id, 'destination_port_id' => $portB->id, 'island_id' => $island->id, 'duration_minutes' => 60]); // ขาไป
$r2 = Route::create(['origin_port_id' => $portB->id, 'destination_port_id' => $portA->id, 'island_id' => $island->id, 'duration_minutes' => 60]); // ขากลับ

function makeTrip(Route $route, Carbon $departs, int $capacity): Trip
{
    return Trip::create(['route_id' => $route->id, 'departs_at' => $departs, 'arrives_at' => $departs->copy()->addHour(), 'price' => 450, 'capacity' => $capacity]);
}

/** สั่งโปรเซสลูกหนึ่งตัวต่อ job พร้อมกัน คืนผลของแต่ละตัว (list ของผลต่อ op) หรือสตริงข้อผิดพลาด */
function spawnAll(array $jobs, int $staffId): array
{
    $start = microtime(true) + 1.8 + 0.15 * count($jobs); // เวลาเริ่มร่วม ให้ทุกโปรเซสบูตเสร็จก่อนแล้วยิงพร้อมกัน
    $handles = [];
    foreach ($jobs as $job) {
        $arg = base64_encode(json_encode($job + ['start' => $start, 'staff' => $staffId]));
        $proc = proc_open([PHP_BINARY, __FILE__, '--child=1', '--job='.$arg], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $handles[] = [$proc, $pipes];
    }
    $results = [];
    foreach ($handles as [$proc, $pipes]) {
        $stdout = trim((string) stream_get_contents($pipes[1]));
        $stderr = trim((string) stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        $lines = $stdout === '' ? [] : preg_split('/\R/', $stdout);
        $decoded = $lines ? json_decode((string) end($lines), true) : null;
        $results[] = is_array($decoded) ? $decoded : 'ลูกไม่ส่งผลกลับ: '.substr($stdout.' '.$stderr, 0, 200);
    }

    return $results;
}

/** รวมผลของทุกโปรเซส → [ok, reject, error, retries, deadlockErrors, errors[], crashed[]] */
function tally(array $results): array
{
    $t = ['ok' => 0, 'reject' => 0, 'error' => 0, 'retries' => 0, 'deadlock' => 0, 'errors' => [], 'crashed' => []];
    foreach ($results as $res) {
        if (! is_array($res)) {
            $t['crashed'][] = $res;
            continue;
        }
        foreach ($res as $r) {
            $t['retries'] += $r['retries'] ?? 0;
            match ($r['r']) {
                'OK' => $t['ok']++,
                'REJECT' => $t['reject']++,
                default => (function () use (&$t, $r) {
                    $t['error']++;
                    $t['errors'][] = $r['m'] ?? '?';
                    if (preg_match('/deadlock|1213|1020|40001/i', $r['m'] ?? '')) {
                        $t['deadlock']++;
                    }
                })(),
            };
        }
    }

    return $t;
}

$summary = [];
$allPassed = true;
$failureNotes = [];

// ---------------------------------- single ----------------------------------
function runSingle(int $round, int $processes, Route $r1, int $staffId): array
{
    $trip = makeTrip($r1, now()->addDays(2)->startOfDay()->addHours(6)->addMinutes($round), 1);
    $jobs = [];
    for ($i = 1; $i <= $processes; $i++) {
        $jobs[] = ['ops' => [['type' => 'create', 'out' => $trip->id, 'ret' => null, 'pax' => 1, 'key' => "single-{$trip->id}-{$i}"]]];
    }
    $t = tally(spawnAll($jobs, $staffId));
    $seats = (int) Trip::find($trip->id)->seats_taken;
    $legs = BookingLeg::where('trip_id', $trip->id)->count();
    $pass = $t['ok'] === 1 && $t['reject'] === $processes - 1 && $t['error'] === 0 && ! $t['crashed'] && $seats === 1 && $legs === 1;
    $note = $pass ? '' : "สำเร็จ={$t['ok']} ปฏิเสธ={$t['reject']} error={$t['error']} seats_taken={$seats}/1 legs={$legs} ".implode(' | ', array_merge($t['errors'], $t['crashed']));

    return [$pass, $t, $note];
}

// --------------------------------- roundtrip --------------------------------
function runRoundTrip(int $round, int $processes, Route $r1, Route $r2, int $staffId): array
{
    $day = now()->addDays(3)->startOfDay()->addMinutes($round);
    $returnScarce = $round % 2 === 1; // รอบคี่: ขากลับเหลือ 1 ที่ / รอบคู่: ขาไปเหลือ 1 ที่
    $out = makeTrip($r1, $day->copy()->setTime(8, 0), $returnScarce ? $processes + 5 : 1);
    $ret = makeTrip($r2, $day->copy()->addDay()->setTime(8, 0), $returnScarce ? 1 : $processes + 5);
    $before = Booking::count();

    $jobs = [];
    for ($i = 1; $i <= $processes; $i++) {
        $jobs[] = ['ops' => [['type' => 'create', 'out' => $out->id, 'ret' => $ret->id, 'pax' => 1, 'key' => "rt-{$out->id}-{$i}"]]];
    }
    $t = tally(spawnAll($jobs, $staffId));

    $outSeats = (int) Trip::find($out->id)->seats_taken;
    $retSeats = (int) Trip::find($ret->id)->seats_taken;
    $newBookings = Booking::count() - $before;
    $legs = BookingLeg::whereIn('trip_id', [$out->id, $ret->id])->count();
    // ขาที่ไม่เต็มต้องมี 1 พอดี = ไม่มีที่นั่งค้างจากคำขอที่แพ้อีกขาหนึ่ง
    $pass = $t['ok'] === 1 && $t['reject'] === $processes - 1 && $t['error'] === 0 && ! $t['crashed']
        && $outSeats === 1 && $retSeats === 1 && $newBookings === 1 && $legs === 2;
    $note = $pass ? '' : sprintf('(%s) สำเร็จ=%d ปฏิเสธ=%d error=%d ขาไป seats=%d ขากลับ seats=%d จองใหม่=%d legs=%d %s',
        $returnScarce ? 'ขากลับเหลือ 1' : 'ขาไปเหลือ 1', $t['ok'], $t['reject'], $t['error'], $outSeats, $retSeats, $newBookings, $legs,
        implode(' | ', array_merge($t['errors'], $t['crashed'])));

    return [$pass, $t, $note];
}

// ----------------------------------- mixed ----------------------------------
function runMixed(int $round, int $processes, Route $r1, Route $r2, int $staffId): array
{
    mt_srand($round * 7919);
    $day = now()->addDays(4)->startOfDay()->addMinutes($round * 3);
    // สร้างรอบสลับ role (O=ขาไป B=ขากลับ) เพื่อให้ id ของขาไป/ขากลับสลับมากน้อยต่างกันในแต่ละคู่ที่สุ่ม
    $outTrips = [];
    $retTrips = [];
    foreach (['B', 'O', 'O', 'B', 'B', 'O', 'O', 'B'] as $k => $kind) {
        if ($kind === 'O') {
            $outTrips[] = makeTrip($r1, $day->copy()->setTime(8, $k), 4);
        } else {
            $retTrips[] = makeTrip($r2, $day->copy()->addDay()->setTime(8, $k), 4);
        }
    }
    $tripIds = array_merge(array_map(fn ($t) => $t->id, $outTrips), array_map(fn ($t) => $t->id, $retTrips));

    // จองเตรียมไว้ 6 รายการ ครึ่งหนึ่งตั้งให้หมดเวลาแล้ว (ให้ expire/ยกเลิกชนกับการจองใหม่)
    $svc = app(BookingService::class);
    $seeded = [];
    for ($i = 0; $i < 6; $i++) { // กระจายเท่า ๆ กัน (ไม่สุ่ม) ให้การเตรียมข้อมูลไม่เต็มเอง ความสุ่มอยู่ที่ขั้นแข่งขันด้านล่าง
        $o = $outTrips[$i % count($outTrips)];
        $r = $retTrips[($i + 1) % count($retTrips)];
        $seeded[] = $svc->create(['outbound_trip_id' => $o->id, 'return_trip_id' => $r->id, 'passengers' => 1, 'contact_name' => 'seed', 'contact_phone' => '0811111111', 'contact_email' => 'seed@example.test', 'idempotency_key' => "seed-{$round}-{$i}"])->id;
    }
    Booking::whereIn('id', array_slice($seeded, 0, 3))->update(['expires_at' => now()->subMinute()]);

    $jobs = [];
    for ($p = 1; $p <= $processes; $p++) {
        $ops = [];
        for ($k = 1; $k <= 3; $k++) {
            $roll = mt_rand(1, 100);
            if ($roll <= 60) {
                $ops[] = ['type' => 'create', 'out' => $outTrips[array_rand($outTrips)]->id, 'ret' => $retTrips[array_rand($retTrips)]->id, 'pax' => mt_rand(1, 2), 'key' => "mix-{$round}-{$p}-{$k}"];
            } elseif ($roll <= 85) {
                $ops[] = ['type' => 'cancel', 'id' => $seeded[array_rand($seeded)]];
            } else {
                $ops[] = ['type' => 'expire'];
            }
        }
        $jobs[] = ['ops' => $ops];
    }
    $t = tally(spawnAll($jobs, $staffId));

    // ตรวจความถูกต้องหลังจบ: ที่นั่งที่กันไว้ของทุกรอบเรือ = ผลรวมที่นั่งของการจองที่ยังไม่ถูกคืน และอยู่ในโควตา
    $problems = [];
    foreach (DB::table('trips')->whereIn('id', $tripIds)->get() as $trip) {
        $held = (int) DB::table('booking_legs')->join('bookings', 'bookings.id', '=', 'booking_legs.booking_id')
            ->where('booking_legs.trip_id', $trip->id)->whereNull('bookings.seats_released_at')->sum('booking_legs.passengers');
        if ($held !== (int) $trip->seats_taken) {
            $problems[] = "trip#{$trip->id} seats_taken={$trip->seats_taken} แต่การจองที่ยังไม่คืนรวม={$held}";
        }
        if ($trip->seats_taken > $trip->capacity) {
            $problems[] = "trip#{$trip->id} จองเกินโควตา {$trip->seats_taken}/{$trip->capacity}";
        }
    }
    $inconsistent = Booking::where(fn ($q) => $q->whereNull('seats_released_at')->whereIn('booking_status', ['cancelled', 'expired']))
        ->orWhere(fn ($q) => $q->whereNotNull('seats_released_at')->whereIn('booking_status', ['pending', 'confirmed']))->count();
    if ($inconsistent > 0) {
        $problems[] = "สถานะการจองไม่สอดคล้องกับการคืนที่นั่ง {$inconsistent} รายการ";
    }

    $pass = $t['error'] === 0 && ! $t['crashed'] && ! $problems;
    $note = $pass ? '' : sprintf('error=%d %s %s', $t['error'], implode(' | ', array_merge($t['errors'], $t['crashed'])), implode(' ; ', $problems));

    return [$pass, $t, $note];
}

// ------------------------------ เลขจองพร้อมกัน ------------------------------
/** ลำดับ BK ของวันนี้ (เวลาไทย) ที่มีอยู่ใน bookings เทียบเป็นตัวเลข */
function todaySequences(): array
{
    $prefix = 'BK'.now(BookingReference::TIMEZONE)->format('ymd');

    return Booking::where('reference', 'like', $prefix.'%')->pluck('reference')
        ->map(fn ($r) => (int) substr($r, strlen($prefix)))->sort()->values()->all();
}

/** ตรวจเลขของคำขอที่สำเร็จ: ไม่ซ้ำ และต่อกันเป็น M+1..M+n พอดี */
function checkSequence(array $results, int $highestBefore, int $expected): array
{
    $refs = [];
    $late = 0;
    foreach ($results as $res) {
        foreach (is_array($res) ? $res : [] as $r) {
            if (($r['r'] ?? '') === 'OK') {
                $refs[] = $r['ref'];
                $late += ($r['late'] ?? false) ? 1 : 0;
            }
        }
    }
    $prefix = 'BK'.now(BookingReference::TIMEZONE)->format('ymd');
    $seqs = array_map(fn ($r) => (int) substr($r, strlen($prefix)), $refs);
    sort($seqs);
    $problems = [];
    if (count($refs) !== count(array_unique($refs))) {
        $problems[] = 'เลขซ้ำ: '.implode(',', array_keys(array_filter(array_count_values($refs), fn ($c) => $c > 1)));
    }
    if ($seqs !== range($highestBefore + 1, $highestBefore + $expected)) {
        $problems[] = 'ลำดับไม่ต่อกัน (ก่อนยิงสูงสุด '.$highestBefore.'): '.implode(',', $seqs);
    }
    $all = todaySequences();
    if (count($all) !== count(array_unique($all))) {
        $problems[] = 'มีเลขซ้ำในตาราง bookings';
    }

    return [$problems, $refs, $late];
}

function runRefNew(int $round, int $processes, Route $r1, int $staffId): array
{
    $day = now()->addDays(5)->startOfDay()->addMinutes($round * 60);
    $trips = [];
    for ($i = 0; $i < $processes; $i++) {
        $trips[] = makeTrip($r1, $day->copy()->addMinutes($i), 5);
    }
    // แถวตัวนับของวันนี้ยังไม่มี: ทุกคำขอแข่งกันสร้างแถวเดียวกัน (และต้องต่อจากเลข BK ที่มีอยู่แล้วของวัน)
    DB::table('booking_reference_counters')->where('day', now(BookingReference::TIMEZONE)->toDateString())->delete();
    $highest = max([0, ...todaySequences()]);

    $jobs = [];
    foreach ($trips as $i => $trip) {
        $jobs[] = ['ops' => [['type' => 'create', 'out' => $trip->id, 'ret' => null, 'pax' => 1, 'key' => "refnew-{$round}-{$i}"]]];
    }
    $results = spawnAll($jobs, $staffId);
    $t = tally($results);
    [$problems, $refs, $late] = checkSequence($results, $highest, $processes);

    $pass = $t['ok'] === $processes && $t['error'] === 0 && ! $t['crashed'] && ! $problems;
    $note = sprintf('สำเร็จ=%d error=%d เลข %s..%s โปรเซสบูตช้า=%d %s', $t['ok'], $t['error'], $refs ? min($refs) : '-', $refs ? max($refs) : '-', $late,
        implode(' | ', array_merge($problems, $t['errors'], $t['crashed'])));

    return [$pass, $t, $note];
}

function runRefSame(int $round, int $processes, Route $r1, int $staffId): array
{
    $capacity = max(1, intdiv($processes * 3, 5)); // 20 คำขอ → 12 ที่นั่ง
    $trip = makeTrip($r1, now()->addDays(6)->startOfDay()->addMinutes($round), $capacity);
    $highest = max([0, ...todaySequences()]);

    $jobs = [];
    for ($i = 1; $i <= $processes; $i++) {
        $jobs[] = ['ops' => [['type' => 'create', 'out' => $trip->id, 'ret' => null, 'pax' => 1, 'key' => "refsame-{$round}-{$i}"]]];
    }
    $results = spawnAll($jobs, $staffId);
    $t = tally($results);
    [$problems, $refs, $late] = checkSequence($results, $highest, $capacity);
    $seats = (int) Trip::find($trip->id)->seats_taken;
    $legs = BookingLeg::where('trip_id', $trip->id)->count();

    $pass = $t['ok'] === $capacity && $t['reject'] === $processes - $capacity && $t['error'] === 0 && ! $t['crashed']
        && $seats === $capacity && $legs === $capacity && ! $problems;
    $note = sprintf('สำเร็จ=%d ปฏิเสธ=%d error=%d seats_taken=%d/%d เลข %s..%s โปรเซสบูตช้า=%d %s', $t['ok'], $t['reject'], $t['error'], $seats, $capacity,
        $refs ? min($refs) : '-', $refs ? max($refs) : '-', $late, implode(' | ', array_merge($problems, $t['errors'], $t['crashed'])));

    return [$pass, $t, $note];
}
// ------------------------------- คำขอซ้ำพร้อมกัน -------------------------------
/** dupkey (ยิง BookingService) และ duppay (ยิง Wizard::pay): ทุกโปรเซสคือคำขอเดียวกันของลูกค้าคนเดียว */
function runDuplicate(string $kind, int $round, int $processes, Route $r1, int $staffId): array
{
    $pax = 2;
    $scarce = $round % 2 === 1; // รอบคี่: ที่นั่งพอแค่การจองเดียว / รอบคู่: ที่นั่งเหลือเยอะ (จับการจองซ้ำ)
    $departs = now()->addDays($kind === 'dupkey' ? 7 : 8)->startOfDay()->addHours(6)->addMinutes($round);
    $trip = makeTrip($r1, $departs, $scarce ? $pax : $pax * ($processes + 1));
    $before = Booking::count();
    $op = $kind === 'dupkey'
        ? ['type' => 'create', 'out' => $trip->id, 'ret' => null, 'pax' => $pax, 'key' => "dupkey-{$trip->id}"]
        : ['type' => 'pay', 'session' => substr(hash('sha256', "duppay-{$trip->id}"), 0, 40), 'state' => [
            'tripType' => 'oneway', 'outPortId' => $r1->origin_port_id, 'outIslandId' => $r1->island_id,
            'outDate' => $departs->toDateString(), 'outTripId' => $trip->id,
            'contactName' => 'race', 'contactPhone' => '0811111111', 'emergencyPhone' => '0822222222',
            'contactEmail' => 'race@example.test', 'arrivalBy' => 'car',
            'totalPax' => $pax, 'adults' => $pax, 'children' => 0, 'childAges' => [], 'pet' => 'no',
        ]];
    $results = spawnAll(array_fill(0, $processes, ['ops' => [$op]]), $staffId);
    $t = tally($results);

    $targets = [];
    $why = [];
    foreach ($results as $res) {
        foreach (is_array($res) ? $res : [] as $r) {
            if ($r['r'] === 'OK') {
                $targets[] = $r['ref'] ?? $r['url'];
            } elseif (! empty($r['m'])) {
                $why[$r['m']] = true;
            }
        }
    }
    $seats = (int) Trip::find($trip->id)->seats_taken;
    $newBookings = Booking::count() - $before;
    $pass = $t['ok'] === $processes && $t['reject'] === 0 && $t['error'] === 0 && ! $t['crashed']
        && count(array_unique($targets)) === 1 && $newBookings === 1 && $seats === $pax;
    $note = $pass ? '' : sprintf('(%s) สำเร็จ=%d ปฏิเสธ=%d error=%d ปลายทางต่างกัน=%d จองใหม่=%d seats_taken=%d/%d %s',
        $scarce ? 'ที่นั่งพอดี' : 'ที่นั่งเหลือเยอะ', $t['ok'], $t['reject'], $t['error'], count(array_unique($targets)), $newBookings, $seats, $trip->capacity,
        implode(' | ', array_slice(array_merge(array_keys($why), $t['errors'], $t['crashed']), 0, 3)));

    return [$pass, $t, $note];
}

// -------------------- คืนที่นั่งหมดเวลา พร้อมการจองใหม่ --------------------
/**
 * รอบเรือเต็มด้วยการจองที่หมดเวลาแล้ว E รายการ (ยังไม่คืน) → โปรเซสครึ่งหนึ่งจองใหม่ 1 ที่นั่งต่อคน ที่เหลือสั่งคืนที่นั่งพร้อมกัน
 * (สลับระหว่าง expireDue ตรงๆ กับ expireDueThrottled) ต้องไม่มี error/deadlock ผู้จองใหม่ได้ที่นั่งครบ (create คืนที่หมดเวลาก่อนเสมอ)
 * และหลังจบ: การจองเดิมทุกรายการ expired + คืนครั้งเดียว (seats_taken = จำนวนผู้จองใหม่ ไม่ติดลบ ไม่เกินโควตา)
 */
function runExpireNew(int $round, int $processes, Route $r1, int $staffId): array
{
    $expired = max(2, intdiv($processes, 2));
    $trip = makeTrip($r1, now()->addDays(7)->startOfDay()->addHours(5)->addMinutes($round), $expired);
    $svc = app(BookingService::class);
    $old = [];
    for ($i = 1; $i <= $expired; $i++) {
        $old[] = $svc->create(['outbound_trip_id' => $trip->id, 'passengers' => 1, 'contact_name' => 'old', 'contact_phone' => '0811111111',
            'contact_email' => 'old@example.test', 'idempotency_key' => "expirenew-old-{$round}-{$i}"])->id;
    }
    Booking::whereIn('id', $old)->update(['expires_at' => now()->subMinutes(5)]);

    $jobs = [];
    $creators = 0;
    for ($i = 1; $i <= $processes; $i++) {
        if ($i % 2 === 1 && $creators < $expired) {
            $creators++;
            $jobs[] = ['ops' => [['type' => 'create', 'out' => $trip->id, 'ret' => null, 'pax' => 1, 'key' => "expirenew-new-{$round}-{$i}"]]];
        } else {
            $jobs[] = ['ops' => [['type' => $i % 4 === 0 ? 'expire_throttled' : 'expire']]];
        }
    }
    $t = tally(spawnAll($jobs, $staffId));
    $seats = (int) Trip::find($trip->id)->seats_taken;
    $released = Booking::whereIn('id', $old)->where('booking_status', 'expired')->whereNotNull('seats_released_at')->count();
    $legs = BookingLeg::where('trip_id', $trip->id)->count();
    $active = Booking::whereIn('id', BookingLeg::where('trip_id', $trip->id)->pluck('booking_id'))->whereNull('seats_released_at')->count();
    $expireOps = $processes - $creators;

    $pass = $t['ok'] === $creators + $expireOps && $t['reject'] === 0 && $t['error'] === 0 && ! $t['crashed']
        && $released === $expired && $seats === $creators && $active === $creators && $legs === $expired + $creators;
    $note = "ok={$t['ok']} reject={$t['reject']} error={$t['error']} คืนแล้ว={$released}/{$expired} seats_taken={$seats}/{$creators} active={$active} legs={$legs} ".implode(' | ', array_merge($t['errors'], $t['crashed']));

    return [$pass, $t, $note];
}

// ------------------------ ชำระเงินออนไลน์ (Omise ปลอม) ------------------------
/**
 * paidrace  จ่ายสำเร็จ 1 charge: โปรเซสสลับ sync (polling/ปุ่ม/reconcile) กับหน้า return พร้อมกัน → ยืนยันครั้งเดียว ที่นั่งไม่เปลี่ยน ไม่มี error/ต้องคืนเงิน
 * paidlate  การจองหมดเวลาและคืนที่นั่งแล้ว (รอบเหลือพอดีที่นั่งของการจองนี้) จ่ายสำเร็จพร้อมกับ "การจองใหม่" ที่แย่งที่นั่งเดียวกัน
 *           → ผู้ชนะมีคนเดียว: ยืนยันการจองเดิม (การจองใหม่ถูกปฏิเสธ) หรือการจองใหม่ได้ที่ (การจองเดิม refund_required/no_seats) ห้ามเกินโควตา ห้ามเงียบ
 * paidmulti จ่ายสำเร็จ 2 charge ของการจองเดียวพร้อมกัน → ยืนยันด้วยใบเดียว อีกใบ refund_required/duplicate ที่นั่งไม่เปลี่ยน
 * paidslip  (10.1 ข้อ 1) จ่ายสำเร็จพร้อมกับที่ลูกค้าแนบสลิปโอน → ยืนยันด้วยออนไลน์ครั้งเดียว สลิปที่เข้ามาทัน = duplicate_transfer (ห้าม verified เงียบ/ห้ามค้าง submitted) ที่เหลือถูกปฏิเสธ
 * paiddeparted (10.1 ข้อ 2) จ่ายสำเร็จหลังเรือออก พร้อมกันหลายโปรเซส → ไม่ยืนยัน refund_required/departed ใบเดียว ที่นั่งไม่เปลี่ยน
 */
function runPaid(string $kind, int $round, int $processes, Route $r1, int $staffId): array
{
    config(['services.omise.secret_key' => 'skey_test_race_not_a_real_key']);
    $gw = new Tests\Support\FakePaymentGateway;
    app()->forgetInstance(App\Services\PaymentConfirmer::class); // สร้างใหม่ด้วย gateway ปลอมด้านล่าง
    app()->instance(App\Payments\PaymentGateway::class, $gw);

    $pax = 2;
    $day = ['paidrace' => 9, 'paidlate' => 10, 'paidmulti' => 11, 'paidslip' => 12, 'paiddeparted' => 13][$kind];
    $capacity = $kind === 'paidlate' ? $pax : $pax * 4;
    $trip = makeTrip($r1, now()->addDays($day)->startOfDay()->addHours(5)->addMinutes($round), $capacity);
    $svc = app(BookingService::class);
    $booking = $svc->create(['outbound_trip_id' => $trip->id, 'passengers' => $pax, 'contact_name' => 'paid', 'contact_phone' => '0811111111',
        'contact_email' => 'paid@example.test', 'idempotency_key' => "{$kind}-{$round}-".bin2hex(random_bytes(4))]);

    $pay = app(App\Services\OnlinePaymentService::class);
    $payments = [$pay->start($booking, 'promptpay')];
    if ($kind === 'paidmulti') {
        $payments[] = $pay->start($booking, 'mobile_banking_scb'); // เปลี่ยนวิธี: ใบแรก abandoned แต่ยังถูก sync
    }
    $charges = array_map(fn ($p) => ['id' => $p->charge_id, 'amount' => (int) $p->amount_satang,
        'metadata' => ['booking_id' => (string) $booking->id, 'payment_id' => (string) $p->id]], $payments);

    if ($kind === 'paidlate') {
        Booking::whereKey($booking->id)->update(['expires_at' => now()->subMinutes(5)]);
        $svc->expireDue(); // คืนที่นั่งแล้ว รอบเหลือ $pax ที่พอดี
    }

    if ($kind === 'paiddeparted') {
        Trip::whereKey($trip->id)->update(['departs_at' => now()->subMinute(), 'arrives_at' => now()->addHour()]); // เรือออกไปแล้ว ขณะที่การจองยังอยู่ในเวลาถือ
    }

    $jobs = [];
    $competitors = 0;
    $slipOps = 0;
    for ($i = 1; $i <= $processes; $i++) {
        $p = $payments[$i % count($payments)];
        if ($kind === 'paidslip' && $i % 2 === 0) {
            $slipOps++;
            $ops = [['type' => 'slip', 'bid' => $booking->id, 'amount' => (int) $booking->total_amount]];
        } elseif ($kind === 'paidlate' && $i % 4 === 0) {
            $competitors++;
            $ops = [['type' => 'create', 'out' => $trip->id, 'ret' => null, 'pax' => $pax, 'key' => "paidlate-new-{$round}-{$i}"]];
        } else {
            $ops = [$i % 3 === 0 ? ['type' => 'return', 'token' => $p->return_token] : ['type' => 'sync', 'pid' => $p->id]];
        }
        $jobs[] = ['ops' => $ops, 'charges' => $charges];
    }
    $t = tally(spawnAll($jobs, $staffId));

    $seats = (int) Trip::find($trip->id)->seats_taken;
    $b = Booking::find($booking->id);
    $rows = App\Models\OnlinePayment::whereIn('id', array_map(fn ($p) => $p->id, $payments))->get();
    $verified = $rows->where('status', 'verified')->count();
    $refund = $rows->where('status', 'refund_required');
    $newBookings = Booking::where('id', '!=', $booking->id)->whereIn('id', BookingLeg::where('trip_id', $trip->id)->pluck('booking_id'))->whereNull('seats_released_at')->count();
    $okState = false;
    $why = '';
    if ($kind === 'paidrace') {
        $okState = $b->booking_status === 'confirmed' && $verified === 1 && $refund->count() === 0 && $seats === $pax;
    } elseif ($kind === 'paidmulti') {
        $okState = $b->booking_status === 'confirmed' && $verified === 1 && $refund->count() === 1 && $refund->first()->refund_reason === 'duplicate' && $seats === $pax;
    } elseif ($kind === 'paidslip') {
        $slips = App\Models\Payment::where('booking_id', $booking->id)->get();
        $okState = $b->booking_status === 'confirmed' && $verified === 1 && $refund->count() === 0 && $seats === $pax
            && $slips->every(fn ($sl) => $sl->status === 'duplicate_transfer' && $sl->reviewed_by === null); // ไม่มีสลิป verified เงียบ/submitted ค้าง
        $why = $slips->count().' สลิปโอนซ้ำถูกทำเครื่องหมาย';
    } elseif ($kind === 'paiddeparted') {
        $okState = $b->booking_status === 'pending' && $verified === 0 && $refund->count() === 1 && $refund->first()->refund_reason === 'departed' && $seats === $pax;
    } else { // paidlate: ผู้ชนะมีคนเดียว
        $paidWins = $b->booking_status === 'confirmed' && $verified === 1 && $refund->count() === 0 && $newBookings === 0 && $seats === $pax;
        $newWins = $b->booking_status === 'expired' && $verified === 0 && $refund->count() === 1 && $refund->first()->refund_reason === 'no_seats' && $newBookings === 1 && $seats === $pax;
        $okState = $paidWins || $newWins;
        $why = $paidWins ? 'จ่ายชนะ' : ($newWins ? 'จองใหม่ชนะ (ต้องคืนเงิน)' : '');
    }
    // error/ถูกปฏิเสธ: create ของ paidlate ถูกปฏิเสธได้ตามปกติ นอกนั้นต้องไม่มี error
    $okReject = match ($kind) { 'paidlate' => $t['reject'] <= $competitors, 'paidslip' => $t['reject'] <= $slipOps, default => $t['reject'] === 0 };
    $pass = $okState && $okReject && $t['error'] === 0 && ! $t['crashed'];
    $note = $pass ? $why : sprintf('booking=%s verified=%d refund=%d(%s) newBookings=%d seats_taken=%d/%d ok=%d reject=%d error=%d %s', $b->booking_status, $verified,
        $refund->count(), $refund->pluck('refund_reason')->implode(','), $newBookings, $seats, $pax, $t['ok'], $t['reject'], $t['error'], implode(' | ', array_merge($t['errors'], $t['crashed'])));

    return [$pass, $t, $note];
}

// ---------------------------------- วนรอบ -----------------------------------
$scenarios = $scenario === 'all' ? ['single', 'roundtrip', 'mixed', 'refnew', 'refsame', 'dupkey', 'duppay', 'expirenew', 'paidrace', 'paidlate', 'paidmulti', 'paidslip', 'paiddeparted'] : [$scenario];
$titles = ['single' => 'เที่ยวเดียวแย่งที่นั่งสุดท้าย', 'roundtrip' => '(ก) ไป–กลับพร้อมกัน ที่นั่งสุดท้ายของอีกขา', 'mixed' => '(ข) งานผสม ล็อกสลับลำดับ จอง/ยกเลิก/คืนที่นั่ง',
    'refnew' => 'เลขจอง (ก) คนละรอบ แถวตัวนับของวันยังไม่มี', 'refsame' => 'เลขจอง (ข) รอบเดียวกัน ที่นั่งไม่พอบางส่วน',
    'dupkey' => 'คำขอซ้ำพร้อมกัน key เดียวกัน (service)', 'duppay' => 'กดจ่ายซ้ำพร้อมกัน (Wizard::pay)',
    'expirenew' => 'คืนที่นั่งการจองหมดเวลาพร้อมกับการจองใหม่ (รอบเต็ม)',
    'paidrace' => 'จ่ายออนไลน์สำเร็จ: webhook/polling/หน้า return พร้อมกัน',
    'paidlate' => 'จ่ายสำเร็จหลังหมดเวลา แย่งที่นั่งสุดท้ายกับการจองใหม่',
    'paidmulti' => 'จ่ายสำเร็จสอง charge ของการจองเดียว (จ่ายซ้ำ)',
    'paidslip' => 'จ่ายออนไลน์สำเร็จพร้อมกับแนบสลิปโอน (ต้องไม่ปิดสลิปเงียบ)',
    'paiddeparted' => 'จ่ายสำเร็จหลังเรือออก พร้อมกันหลายโปรเซส (ต้องไม่ยืนยัน)'];
$started = microtime(true);

foreach ($scenarios as $name) {
    echo "\n== {$titles[$name]} ({$rounds} รอบ × {$processes} โปรเซส) ==\n";
    $agg = ['pass' => 0, 'fail' => 0, 'ok' => 0, 'reject' => 0, 'error' => 0, 'retries' => 0, 'deadlock' => 0];
    for ($round = 1; $round <= $rounds; $round++) {
        [$pass, $t, $note] = match ($name) {
            'single' => runSingle($round, $processes, $r1, $staff->id),
            'roundtrip' => runRoundTrip($round, $processes, $r1, $r2, $staff->id),
            'mixed' => runMixed($round, $processes, $r1, $r2, $staff->id),
            'refnew' => runRefNew($round, $processes, $r1, $staff->id),
            'refsame' => runRefSame($round, $processes, $r1, $staff->id),
            'dupkey', 'duppay' => runDuplicate($name, $round, $processes, $r1, $staff->id),
            'expirenew' => runExpireNew($round, $processes, $r1, $staff->id),
            'paidrace', 'paidlate', 'paidmulti', 'paidslip', 'paiddeparted' => runPaid($name, $round, $processes, $r1, $staff->id),
        };
        $agg[$pass ? 'pass' : 'fail']++;
        foreach (['ok', 'reject', 'error', 'retries', 'deadlock'] as $k) {
            $agg[$k] += $t[$k];
        }
        if (! $pass) {
            echo "  รอบ {$round}: ไม่ผ่าน — {$note}\n";
        } elseif (str_starts_with($name, 'ref')) {
            printf("  รอบ %2d: ผ่าน retry=%d — %s\n", $round, $t['retries'], trim($note));
        } elseif ($t['retries'] > 0 || $round % 5 === 0 || $round === $rounds) {
            printf("  รอบ %2d: ผ่าน (สำเร็จ=%d ปฏิเสธ=%d error=%d retry=%d)\n", $round, $t['ok'], $t['reject'], $t['error'], $t['retries']);
        }
    }
    $summary[$name] = $agg;
    $allPassed = $allPassed && $agg['fail'] === 0;
}

echo "\n==================== สรุป ====================\n";
foreach ($summary as $name => $a) {
    printf("%-52s ผ่าน %d/%d รอบ | คำขอ: สำเร็จ=%d ปฏิเสธ=%d error=%d | retry ที่เกิดขึ้น=%d | deadlock/1020 ที่หลุดถึงผู้ใช้=%d\n",
        $titles[$name], $a['pass'], $a['pass'] + $a['fail'], $a['ok'], $a['reject'], $a['error'], $a['retries'], $a['deadlock']);
}
printf("เวลารวม %.0f วินาที\n", microtime(true) - $started);
echo $allPassed ? "ผลรวม: ผ่านทุกรอบ\n" : "ผลรวม: มีรอบที่ไม่ผ่าน\n";
exit($allPassed ? 0 : 1);
