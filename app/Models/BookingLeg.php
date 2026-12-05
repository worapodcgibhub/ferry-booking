<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingLeg extends Model
{
    protected $guarded = [];

    public function booking() { return $this->belongsTo(Booking::class); }
    public function trip() { return $this->belongsTo(Trip::class); }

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

        $groups = [
            ['ผู้ใหญ่', $this->adults, $this->unit_price],
            ['เด็ก', $this->children_paid, $this->child_unit_price],
            ['เด็กเล็ก (ฟรี)', $this->children_free, 0],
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
