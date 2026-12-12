<?php

namespace App\Livewire\Admin;

use App\Support\FerrySettings;
use Livewire\Component;

/** ตั้งค่าระบบ (เฉพาะเจ้าของระบบ): อายุเริ่มเก็บเงินของเด็ก */
class Settings extends Component
{
    /** ช่องกรอก (สตริงจากฟอร์ม ตรวจเป็นจำนวนเต็มก่อนบันทึก) */
    public string $chargeStartAge = '';

    public ?string $flash = null;

    public function mount(): void
    {
        $this->authorizeOwner();
        $this->chargeStartAge = (string) FerrySettings::childChargeStartAge();
    }

    public function save(): void
    {
        // route อยู่ใน group owner แล้ว ตรวจซ้ำที่ action เพราะคำขอ Livewire ส่งตรงมาที่ component ได้
        $this->authorizeOwner();
        $this->flash = null;
        $this->chargeStartAge = trim($this->chargeStartAge);
        $max = FerrySettings::maxChildChargeStartAge();

        $this->validate([
            'chargeStartAge' => ['required', 'regex:/^\d{1,2}$/', 'integer', 'min:0', 'max:'.$max],
        ], [
            'chargeStartAge.required' => 'กรุณากรอกอายุเริ่มเก็บเงิน',
            'chargeStartAge.regex' => "กรอกเป็นจำนวนเต็ม 0–{$max} ปี",
            'chargeStartAge.integer' => "กรอกเป็นจำนวนเต็ม 0–{$max} ปี",
            'chargeStartAge.min' => "กรอกเป็นจำนวนเต็ม 0–{$max} ปี",
            'chargeStartAge.max' => "อายุเริ่มเก็บเงินต้องไม่เกิน {$max} ปี (อายุ {$max} ปีขึ้นไปจ่ายราคาผู้ใหญ่อยู่แล้ว)",
        ]);

        FerrySettings::setChildChargeStartAge((int) $this->chargeStartAge);
        $this->chargeStartAge = (string) FerrySettings::childChargeStartAge();
        $this->flash = 'บันทึกการตั้งค่าแล้ว มีผลกับการจองใหม่ การจองเดิมไม่เปลี่ยนยอดและที่นั่ง';
    }

    private function authorizeOwner(): void
    {
        abort_unless(auth()->user()?->isOwner(), 403, 'เฉพาะเจ้าของระบบเท่านั้น');
    }

    /**
     * ช่วงอายุตามค่าที่ใช้อยู่ (แสดงผล): [ป้าย, ช่วงอายุ หรือ null ถ้าไม่มีช่วงนี้]
     *
     * @return list<array{0: string, 1: ?string}>
     */
    private function bands(int $start): array
    {
        $childMax = (int) config('ferry.child_max_age');

        return [
            ['ฟรี นั่งกับผู้ปกครอง (หรือซื้อที่นั่งราคาเด็ก)', $start > 0 ? '0–'.($start - 1).' ปี' : null],
            ['ราคาเด็ก', $start <= $childMax ? $start.'–'.$childMax.' ปี' : null],
            ['ราคาผู้ใหญ่', ($childMax + 1).' ปีขึ้นไป'],
        ];
    }

    public function render()
    {
        $start = FerrySettings::childChargeStartAge();

        return view('livewire.admin.settings', [
            'current' => $start,
            'max' => FerrySettings::maxChildChargeStartAge(),
            'bands' => $this->bands($start),
        ])->layout('layouts::admin', ['title' => 'ตั้งค่า']);
    }
}
