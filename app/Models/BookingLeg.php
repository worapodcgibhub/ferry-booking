<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingLeg extends Model
{
    protected $guarded = [];

    /**
     * จำนวน "คน" บนเรือ (นับเด็กเล็กนั่งตักด้วย) สำหรับ query รวมยอด — ข้อมูลเก่าที่ headcount เป็น null ใช้ passengers
     * ระบุชื่อตารางเต็มเพราะตาราง bookings ก็มีคอลัมน์ passengers (กันกำกวมเวลา join)
     * ที่นั่งที่กันไว้ยังเป็น booking_legs.passengers (takeSeats/release ใช้ค่านั้น ไม่เกี่ยวกับค่านี้)
     */
    public const PEOPLE_SQL = 'COALESCE(booking_legs.headcount, booking_legs.passengers)';

    public function booking() { return $this->belongsTo(Booking::class); }
    public function trip() { return $this->belongsTo(Trip::class); }

    /** จำนวนคนบนเรือของขานี้ (ผู้ใหญ่ + เด็กทุกคน รวมเด็กเล็กนั่งตัก); ข้อมูลเก่าที่ headcount เป็น null ใช้ passengers */
    public function people(): int
    {
        return (int) ($this->headcount ?? $this->passengers);
    }

    /** ข้อความ "(ใช้ M ที่นั่ง)" เฉพาะเมื่อที่นั่งไม่เท่าจำนวนคน (รูปแบบเดียวกับตั๋ว) ไม่เช่นนั้นว่าง */
    public function seatsNote(): string
    {
        return (int) $this->passengers !== $this->people() ? '(ใช้ '.(int) $this->passengers.' ที่นั่ง)' : '';
    }

    /**
     * รายการราคาของขานี้จากค่าที่แช่แข็งไว้ตอนจอง: [label, count, unit, amount] เฉพาะกลุ่มที่มีจำนวน
     * ขาของการจองก่อนมีราคาเด็ก (adults เป็น null) แสดงตามเดิม: ผู้โดยสาร × ราคาต่อคน ไม่คำนวณใหม่
     *
     * @return list<array{label: string, count: int, unit: int, amount: int}>
     */
    public function priceLines(): array
    {
        if ($this->adults === null) {
            return [['label' => 'ผู้โดยสาร', 'count' => (int) $this->passengers, 'unit' => (int) $this->unit_price, 'amount' => (int) $this->amount]];
        }

        // การจองตามกฎเดิม (child_seats เป็น null) แสดงเหมือนเดิม การจองใหม่แยกเด็กเล็กที่ซื้อที่นั่งออกจากเด็กตามอายุ
        // และบอกว่าเด็กเล็กฟรีนั่งกับผู้ปกครอง (ผลรวมจำนวน/ยอดเท่าเดิม แยกบรรทัดเท่านั้น)
        $hasSeatInfo = $this->booking?->child_seats !== null;
        $bought = $hasSeatInfo ? min((int) $this->children_paid, $this->booking->childSeatCounts()['bought']) : 0;
        $groups = [
            ['ผู้ใหญ่', $this->adults, $this->unit_price],
            ['เด็ก', (int) $this->children_paid - $bought, $this->child_unit_price],
            ['เด็กเล็กซื้อที่นั่ง (ราคาเด็ก)', $bought, $this->child_unit_price],
            [$hasSeatInfo ? 'เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง)' : 'เด็กเล็ก (ฟรี)', $this->children_free, 0],
        ];
        $lines = [];
        foreach ($groups as [$label, $count, $unit]) {
            if ((int) $count > 0) {
                $lines[] = ['label' => $label, 'count' => (int) $count, 'unit' => (int) $unit, 'amount' => (int) $count * (int) $unit];
            }
        }

        return $lines;
    }
}
