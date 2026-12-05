<?php

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\BookingLeg;
use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use App\Services\BookingReference;
use App\Services\BookingService;
use Illuminate\Support\Carbon;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

/*
 * เลขจอง BK + ปี ค.ศ. 2 หลัก + เดือน + วัน (วันที่สร้าง เวลาไทย) + ลำดับต่อวัน 4 หลัก เช่น BK2612050001
 * ลำดับเพิ่มแบบ atomic จากตารางนับรายวัน ไม่อ่านเลขล่าสุดแล้วบวกหนึ่ง เกิน 9999 ขยายเป็น 5 หลัก
 */

function referenceMigration(): object
{
    return require database_path('migrations/2026_12_05_000003_create_booking_reference_counters_table.php');
}

function refTrip(int $capacity = 50): Trip
{
    $island = Island::create(['name' => 'เกาะเลขจอง', 'slug' => 'ref-test-'.uniqid()]);
    $a = Port::create(['name' => 'ท่าเลขจอง A']);
    $b = Port::create(['name' => 'ท่าเลขจอง B', 'island_id' => $island->id]);
    $route = Route::create(['origin_port_id' => $a->id, 'destination_port_id' => $b->id, 'island_id' => $island->id, 'duration_minutes' => 60]);
    $day = now()->addDays(3)->startOfDay();

    return Trip::create(['route_id' => $route->id, 'departs_at' => $day->copy()->setTime(8, 0), 'arrives_at' => $day->copy()->setTime(9, 0), 'price' => 600, 'capacity' => $capacity]);
}

function refBook(Trip $trip, int $passengers = 1): Booking
{
    return app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => $passengers, 'contact_name' => 'ผู้จองเลข',
        'contact_phone' => '0810000000', 'contact_email' => 'ref@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

beforeEach(fn () => $this->travelTo(Carbon::parse('2026-12-05 10:00', 'Asia/Bangkok')));

it('migration สร้างตารางนับลำดับรายวัน และ down/up ได้ โดยไม่แตะคอลัมน์เลขจองเดิม', function () {
    expect(Schema::hasColumns('booking_reference_counters', ['day', 'last_number']))->toBeTrue();

    referenceMigration()->down();
    expect(Schema::hasTable('booking_reference_counters'))->toBeFalse()
        ->and(Schema::hasColumn('bookings', 'reference'))->toBeTrue();

    referenceMigration()->up();
    expect(Schema::hasColumns('booking_reference_counters', ['day', 'last_number']))->toBeTrue();
});

it('การจองใหม่ได้เลขรูปแบบ BK + ปีเดือนวันไทย + ลำดับ 4 หลัก', function () {
    $b = refBook(refTrip());

    expect($b->reference)->toBe('BK2612050001')->toMatch('/^BK\d{6}\d{4,}$/');
});

it('สร้างหลายรายการต่อเนื่อง ลำดับเพิ่มทีละ 1 และไม่ซ้ำ', function () {
    $trip = refTrip();
    $refs = collect(range(1, 5))->map(fn () => refBook($trip)->reference);

    expect($refs->all())->toBe(['BK2612050001', 'BK2612050002', 'BK2612050003', 'BK2612050004', 'BK2612050005'])
        ->and($refs->unique())->toHaveCount(5);
});

it('ข้ามเที่ยงคืนเวลาไทย ลำดับเริ่ม 0001 ใหม่', function () {
    $this->travelTo(Carbon::parse('2026-12-05 23:59', 'Asia/Bangkok'));
    $trip = refTrip();
    expect(refBook($trip)->reference)->toBe('BK2612050001')
        ->and(refBook($trip)->reference)->toBe('BK2612050002');

    $this->travelTo(Carbon::parse('2026-12-06 00:01', 'Asia/Bangkok'));
    expect(refBook($trip)->reference)->toBe('BK2612060001');
});

it('ใช้วันที่ตามเวลาไทย แม้นาฬิกาจะถูกตั้งด้วยเวลา UTC', function () {
    // 5 ธ.ค. 17:30 UTC = 6 ธ.ค. 00:30 เวลาไทย
    $this->travelTo(Carbon::parse('2026-12-05 17:30', 'UTC'));

    expect(DB::transaction(fn () => app(BookingReference::class)->next()))->toBe('BK2612060001');
});

it('ลำดับเกิน 9999 ในวันเดียว ขยายเป็น 5 หลักแทนการล้มเหลว', function () {
    DB::table('booking_reference_counters')->insert(['day' => '2026-12-05', 'last_number' => 9998]);
    $trip = refTrip();

    expect(refBook($trip)->reference)->toBe('BK2612059999')
        ->and(refBook($trip)->reference)->toBe('BK26120510000')
        ->and(refBook($trip)->reference)->toBe('BK26120510001');
});

it('การจองที่ล้มเหลวหลังออกเลขแล้ว ไม่กินเลขลำดับ เพราะนับอยู่ในธุรกรรมเดียวกัน', function () {
    $trip = refTrip();
    // ล้มตอนสร้างขาการจอง ซึ่งเกิดหลังออกเลขจองและกันที่นั่งแล้ว
    BookingLeg::creating(function () {
        throw new RuntimeException('ล้มหลังออกเลข');
    });
    expect(fn () => refBook($trip))->toThrow(RuntimeException::class, 'ล้มหลังออกเลข');
    BookingLeg::flushEventListeners();

    expect(Booking::count())->toBe(0)
        ->and(refBook($trip)->reference)->toBe('BK2612050001');
});

it('การจองที่ถูกปฏิเสธ (ที่นั่งไม่พอ) ไม่กินเลขลำดับ', function () {
    $trip = refTrip(capacity: 2);
    expect(fn () => refBook($trip, 3))->toThrow(BookingException::class);

    expect(refBook($trip, 2)->reference)->toBe('BK2612050001');
});

it('ออกเลขด้วยคำสั่งเขียนคำสั่งเดียว (upsert) ไม่ใช่ insert-ignore แล้ว update', function () {
    $sql = [];
    DB::listen(function ($q) use (&$sql) {
        if (str_contains($q->sql, 'booking_reference_counters')) {
            $sql[] = strtolower($q->sql);
        }
    });

    expect(DB::transaction(fn () => app(BookingReference::class)->next()))->toBe('BK2612050001')
        ->and(DB::transaction(fn () => app(BookingReference::class)->next()))->toBe('BK2612050002');

    $writes = array_values(array_filter($sql, fn ($s) => ! str_starts_with($s, 'select')));
    expect($writes)->toHaveCount(2);
    foreach ($writes as $w) {
        expect($w)->toStartWith('insert into')->toContain('on conflict')->toContain('last_number" = last_number + 1')
            ->not->toContain('or ignore');
    }
});

it('การออกเลขเป็นคำสั่งแรกในธุรกรรมของการจอง ก่อนอ่านหรือล็อกรอบเรือ', function () {
    $trip = refTrip();
    $log = [];
    Event::listen(TransactionBeginning::class, function () use (&$log) {
        $log[] = 'BEGIN';
    });
    DB::listen(function ($q) use (&$log) {
        $log[] = strtolower($q->sql);
    });

    refBook($trip);

    $counter = collect($log)->search(fn ($s) => str_contains($s, 'booking_reference_counters'));
    $trips = collect($log)->search(fn ($s) => str_contains($s, 'from "trips"'));
    expect($counter)->toBeInt()->and($trips)->toBeInt()
        ->and($log[$counter - 1])->toBe('BEGIN')
        ->and($counter)->toBeLessThan($trips);
});

it('แถวตัวนับหายกลางวัน: จองต่อได้เลขถัดจากเลข BK สูงสุดของวันนั้น ไม่ซ้ำ', function () {
    $trip = refTrip();
    refBook($trip);
    refBook($trip);
    DB::table('booking_reference_counters')->delete();

    expect(refBook($trip)->reference)->toBe('BK2612050003')
        ->and(refBook($trip)->reference)->toBe('BK2612050004')
        ->and(Booking::pluck('reference')->unique())->toHaveCount(4);
});

it('แถวตัวนับหายหลังเลขเกิน 9999: เทียบลำดับเป็นตัวเลข ไม่ใช่สตริง', function () {
    DB::table('booking_reference_counters')->insert(['day' => '2026-12-05', 'last_number' => 9998]);
    $trip = refTrip();
    refBook($trip); // 9999
    refBook($trip); // 10000
    DB::table('booking_reference_counters')->delete();

    expect(refBook($trip)->reference)->toBe('BK26120510001');
});

it('แถวตัวนับหาย แต่วันนั้นยังไม่มีการจอง BK (มีแต่ของวันอื่น) เริ่ม 0001', function () {
    $trip = refTrip();
    $b = refBook($trip);
    DB::table('bookings')->where('id', $b->id)->update(['reference' => 'BK2612049999']);
    DB::table('booking_reference_counters')->delete();

    expect(refBook($trip)->reference)->toBe('BK2612050001');
});

it('เลขรูปแบบเก่า FB… ที่มีอยู่ไม่ถูกแก้ และเลขใหม่ไม่ชนกับเลขเก่า', function () {
    $trip = refTrip();
    $old = refBook($trip);
    DB::table('bookings')->where('id', $old->id)->update(['reference' => 'FB261205-ABCDE']);

    $new = refBook($trip);
    expect(Booking::find($old->id)->reference)->toBe('FB261205-ABCDE')->and($new->reference)->toBe('BK2612050002');
});
