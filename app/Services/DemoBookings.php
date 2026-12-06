<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * การจองตัวอย่างสำหรับเว็บเดโม สร้างผ่าน BookingService ตัวจริง (ที่นั่งนับถูกด้วยตรรกะเดียวกับลูกค้าจอง)
 * - ชื่อผู้จองขึ้นต้น "ตัวอย่าง" และอีเมลลงท้าย @example.invalid (ใช้เป็นเครื่องหมายสำหรับ --remove)
 * - ไม่สร้างแถว online_payments และไม่ส่งอีเมล (บังคับ mailer = array ระหว่างทำงาน)
 * - สลิปเป็นภาพปลอมที่สร้างเองด้วย GD (ข้อความ SAMPLE) ไม่ใช้สลิปจริง
 * - ที่นั่งเป้าหมายตาม DemoCatalog::SCENARIOS: 9 ธ.ค. 11:00 เหลือ 2 ที่ และ 10 ธ.ค. 11:00 เต็ม
 */
class DemoBookings
{
    public const NAME_PREFIX = 'ตัวอย่าง';

    public const EMAIL_DOMAIN = '@example.invalid';

    public function __construct(private BookingService $bookings) {}

    /** เครื่องหมายการจองตัวอย่าง */
    public function samples()
    {
        return Booking::where('contact_email', 'like', '%'.self::EMAIL_DOMAIN)->where('contact_name', 'like', self::NAME_PREFIX.'%');
    }

    /** ลบเฉพาะการจองตัวอย่าง (พร้อมสลิปตัวอย่าง) แล้วนับที่นั่งใหม่ คืนจำนวนที่ลบ */
    public function remove(): int
    {
        $refs = [];
        $n = DB::transaction(function () use (&$refs) {
            $ids = $this->samples()->pluck('id', 'reference');
            $refs = $ids->keys()->all();
            if ($ids->isEmpty()) {
                return 0;
            }
            DB::table('online_payments')->whereIn('booking_id', $ids->values())->delete(); // ตัวอย่างไม่มี แต่กันไว้ (FK restrict)

            return Booking::whereIn('id', $ids->values())->delete(); // legs/payments ลบตาม cascade
        });
        foreach ($refs as $ref) {
            Storage::disk('local')->deleteDirectory('slips/'.$ref);
        }
        $this->recountSeats();

        return $n;
    }

    /** ล้างการจองทั้งหมด (รวมที่ลูกค้าลอง) ไม่แตะผู้ใช้/เส้นทาง/รอบเรือ คืนจำนวนที่ลบ */
    public function wipeAllBookings(): int
    {
        $n = DB::transaction(function () {
            DB::table('online_payments')->delete();

            return Booking::query()->delete();
        });
        Storage::disk('local')->deleteDirectory('slips');
        $this->recountSeats();

        return $n;
    }

    /** seats_taken ของทุกรอบ = ผลรวมผู้โดยสารของขาที่การจองยังถือที่นั่งอยู่ (ล้างที่นั่งสถานการณ์เดิมที่ไม่มีการจองรองรับ) */
    public function recountSeats(): void
    {
        DB::statement(
            "UPDATE trips SET seats_taken = COALESCE((SELECT SUM(bl.passengers) FROM booking_legs bl
                JOIN bookings b ON b.id = bl.booking_id
                WHERE bl.trip_id = trips.id AND b.booking_status IN ('pending','confirmed') AND b.seats_released_at IS NULL), 0)"
        );
    }

    /** สร้างชุดตัวอย่าง (ลบชุดเดิมก่อน รันซ้ำได้) คืนสรุปจำนวน */
    public function create(): array
    {
        $this->remove();
        config(['mail.default' => 'array']); // ห้ามส่งอีเมลจริงเด็ดขาด

        [$a, $b] = $this->targetTrips();
        $by = new User(); // ผู้ตรวจที่ไม่มีบัญชี (reviewed_by = null) เพื่อไม่ต้องมีผู้ใช้ในฐาน

        // 1-2 ยกเลิก/หมดเวลา: สร้างก่อน (คืนที่นั่งทันที ไม่กระทบเป้าหมาย)
        $c = $this->make(1, 2, $a);
        $this->bookings->cancel($c, $by, 'ตัวอย่าง: ลูกค้าขอยกเลิก');
        $e = $this->make(2, 2, $a);
        Booking::whereKey($e->id)->update(['expires_at' => now()->subMinutes(5)]);
        $this->bookings->release($e->fresh(), 'expired');

        // รอบ 10 ธ.ค. 11:00 (เต็ม 40): จ่ายแล้ว 2 (ไป-กลับ 1) + รอตรวจสลิป 2
        $ret = $this->returnTrip($b);
        $p1 = $this->make(3, 10, $b, $ret);
        $this->verified($p1, $by);
        $this->verified($this->make(4, 10, $b), $by);
        $this->slip($this->make(5, 10, $b));
        $this->slip($this->make(6, 10, $b));

        // รอบ 9 ธ.ค. 11:00 (เหลือ 2): รอชำระ 1, โอนซ้ำต้องคืนเงิน 1, ตัวอย่างเติมที่นั่ง (จ่ายแล้ว) 2
        $pending = $this->make(7, 10, $a);
        Booking::whereKey($pending->id)->update(['expires_at' => $a->departs_at]); // ไม่ให้หมดเวลาใน 60 นาที ค้างไว้เป็นตัวอย่าง
        $dup = $this->make(8, 10, $a);
        $this->verified($dup, $by);
        Payment::where('booking_id', $dup->id)->update(['status' => 'duplicate_transfer', 'review_note' => 'ตัวอย่าง: โอนซ้ำ ต้องตรวจและคืนเงิน']);
        $this->verified($this->make(9, 10, $a), $by);
        $this->verified($this->make(10, 8, $a), $by);

        $this->recountSeats(); // ยืนยันสถานะที่นั่งให้ตรงการจองจริงอีกรอบ

        return ['bookings' => $this->samples()->count(), 'left_a' => $a->fresh()->seats_left, 'left_b' => $b->fresh()->seats_left];
    }

    /** @return array{0: Trip, 1: Trip} [9 ธ.ค. 11:00, 10 ธ.ค. 11:00] ของเส้นทางแหลมศอก→เกาะกูด */
    private function targetTrips(): array
    {
        $found = [];
        foreach (DemoCatalog::SCENARIOS as $s) {
            $trip = Trip::with('route.origin')
                ->where('departs_at', $s['date'].' '.$s['time'].':00')->where('status', 'open')
                ->whereHas('route.origin', fn ($q) => $q->where('name', DemoCatalog::MAINLAND_PORT))
                ->whereHas('route.island', fn ($q) => $q->where('slug', 'koh-kood'))
                ->first();
            if (! $trip) {
                throw new \RuntimeException('ไม่พบรอบ '.$s['date'].' '.$s['time'].' ของเส้นทางแหลมศอก–เกาะกูด รัน ferry:demo-data ก่อน');
            }
            $found[] = $trip;
        }

        return $found;
    }

    private function returnTrip(Trip $out): Trip
    {
        $out->loadMissing('route');

        return Trip::with('route')->where('status', 'open')
            ->whereHas('route', fn ($q) => $q->where('origin_port_id', $out->route->destination_port_id)->where('destination_port_id', $out->route->origin_port_id))
            ->where('departs_at', '>', $out->arrives_at)->orderBy('departs_at')->firstOrFail();
    }

    private function make(int $n, int $pax, Trip $out, ?Trip $ret = null): Booking
    {
        $names = ['ใจดี', 'รักทะเล', 'สายลม', 'แสงตะวัน', 'คลื่นใส', 'ดาวเหนือ', 'ชายหาด', 'เกาะสวย', 'ใบเตย', 'ปลายฟ้า'];

        return $this->bookings->create([
            'outbound_trip_id' => $out->id,
            'return_trip_id' => $ret?->id,
            'passengers' => $pax,
            'contact_name' => self::NAME_PREFIX.' '.$names[$n - 1],
            'contact_phone' => '080000'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'emergency_phone' => '081000'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'contact_email' => 'sample'.$n.self::EMAIL_DOMAIN,
            'arrival_by' => array_keys(Booking::ARRIVAL_LABELS)[$n % 3],
            'idempotency_key' => 'demo-sample-'.$n.'-'.bin2hex(random_bytes(4)),
        ])->fresh();
    }

    /** แนบสลิปตัวอย่าง (สถานะรอตรวจ) */
    private function slip(Booking $b): Booking
    {
        $file = $this->fakeSlip();
        try {
            $this->bookings->submitPayment($b, (int) $b->total_amount, now(), $file);
        } finally {
            @unlink($file->getPathname());
        }

        return $b->fresh();
    }

    /** แนบสลิปแล้วให้ทีมงานตรวจ/ยืนยัน (จ่ายแล้ว) */
    private function verified(Booking $b, User $by): Booking
    {
        $this->slip($b);
        $this->bookings->confirm($b->fresh(), $by);

        return $b->fresh();
    }

    /** ภาพสลิปปลอมที่สร้างเอง: พื้นขาว กรอบ และข้อความ SAMPLE (ASCII) */
    private function fakeSlip(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'slip').'.png';
        $im = imagecreatetruecolor(360, 480);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagerectangle($im, 8, 8, 351, 471, imagecolorallocate($im, 14, 79, 161));
        $ink = imagecolorallocate($im, 30, 41, 59);
        foreach (['SAMPLE TRANSFER SLIP', 'NOT A REAL PAYMENT', '', 'DEMO DATA ONLY'] as $i => $line) {
            imagestring($im, 5, 40, 60 + $i * 28, $line, $ink);
        }
        imagepng($im, $path);
        imagedestroy($im);

        return new UploadedFile($path, 'sample-slip.png', 'image/png', null, true);
    }
}
