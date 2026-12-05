<?php

namespace App\Livewire\Reserve;

use App\Services\WizardOptions;
use Livewire\Component;

/**
 * Wizard จองเรือแบบใหม่ (ขั้น 1–3): 1 เลือกข้อมูลเรือ, 2 วันและรอบขาไป, 3 วันและรอบขากลับ (เฉพาะไป-กลับ)
 * ค่าทั้งหมดอยู่ใน state ของคอมโพเนนต์ ย้อนกลับแล้วค่าไม่หาย ทุกขั้นตรวจฝั่งเซิร์ฟเวอร์ก่อนไปต่อ
 */
class Wizard extends Component
{
    /** หน้าจอของ wizard ทั้ง flow ตามประเภทการเดินทาง (เลขขั้น = ตำแหน่งในรายการนี้) */
    private const SCREENS = [
        'round' => ['boat', 'outbound', 'return', 'passengers', 'summary', 'sent'],
        'oneway' => ['boat', 'outbound', 'passengers', 'summary', 'sent'],
    ];

    /** สีของป้ายขั้นผูกกับหน้าจอ ไม่ใช่ตำแหน่ง */
    private const TONES = [
        'boat' => 'blue', 'outbound' => 'green', 'return' => 'green',
        'passengers' => 'green', 'summary' => 'orange', 'sent' => 'purple',
    ];

    private const STEP_SCREEN = [1 => 'boat', 2 => 'outbound', 3 => 'return'];

    public int $step = 1;
    public string $tripType = 'round';

    public ?int $outPortId = null;
    public ?int $outIslandId = null;
    public ?int $retIslandId = null;
    public ?int $retPortId = null;
    /** true เมื่อผู้ใช้เลือกเกาะขากลับเอง (จากนั้นไม่ตามเกาะปลายทางขาไปแล้ว) */
    public bool $retIslandTouched = false;

    public ?string $outDate = null;
    public ?string $retDate = null;

    public function mount(): void
    {
        $this->outPortId = $this->opts()->originPorts()->first()?->id;
        $this->syncOutIsland();
        $this->outDate = today()->toDateString();
        $this->retDate = $this->outDate;
    }

    // ---------- ขั้น 1: ตัวเลือกต้องตรงกับเส้นทางจริง ----------

    public function updatedOutPortId(): void
    {
        $this->syncOutIsland();
    }

    public function updatedOutIslandId(): void
    {
        $this->syncReturnFromOutbound();
    }

    public function updatedRetIslandId(): void
    {
        $this->retIslandTouched = true;
        $this->syncRetPort();
    }

    public function updatedTripType(): void
    {
        $this->tripType = $this->tripType === 'oneway' ? 'oneway' : 'round';
    }

    private function syncOutIsland(): void
    {
        $islands = $this->opts()->islandsFrom($this->outPortId);
        if (! $islands->contains('id', $this->outIslandId)) {
            $this->outIslandId = $islands->first()?->id;
        }
        $this->syncReturnFromOutbound();
    }

    /** ขากลับเริ่มต้น = จากเกาะปลายทางขาไป กลับเข้าท่าต้นทางขาไป (ถ้าผู้ใช้ยังไม่เลือกเกาะขากลับเอง) */
    private function syncReturnFromOutbound(): void
    {
        if (! $this->retIslandTouched) {
            $this->retIslandId = $this->outIslandId;
            $this->retPortId = null;
        }
        $this->syncRetPort();
    }

    private function syncRetPort(): void
    {
        $ports = $this->opts()->portsFromIsland($this->retIslandId);
        if ($ports->contains('id', $this->retPortId)) {
            return;
        }
        $this->retPortId = $ports->contains('id', $this->outPortId) ? $this->outPortId : $ports->first()?->id;
    }

    // ---------- การนำทาง ----------

    public function next(): void
    {
        $this->resetErrorBag();

        if ($this->step === 1 && $this->validateBoat()) {
            $this->step = 2;
        }
    }

    public function back(): void
    {
        $this->resetErrorBag();
        $this->step = max(1, $this->step - 1);
    }

    private function validateBoat(): bool
    {
        if (! $this->opts()->outboundRoute($this->outPortId, $this->outIslandId)) {
            $this->addError('outIslandId', 'ยังไม่มีเรือจากท่านี้ไปเกาะที่เลือก กรุณาเลือกเกาะอื่น');
        }
        if ($this->isRound() && ! $this->opts()->returnRoute($this->retIslandId, $this->retPortId)) {
            $this->addError('retPortId', 'ยังไม่มีเรือขากลับจากเกาะที่เลือกไปท่านี้ กรุณาเลือกท่าอื่น');
        }

        return $this->getErrorBag()->isEmpty();
    }

    private function opts(): WizardOptions
    {
        return app(WizardOptions::class);
    }

    private function isRound(): bool
    {
        return $this->tripType === 'round';
    }

    // ---------- แสดงผล ----------

    public function render()
    {
        $screens = self::SCREENS[$this->tripType];
        $screen = self::STEP_SCREEN[$this->step];

        return view('livewire.reserve.wizard', [
            'position' => array_search($screen, $screens, true) + 1,
            'total' => count($screens),
            'tone' => self::TONES[$screen],
            'tones' => array_map(fn ($s) => self::TONES[$s], $screens),
            'title' => ['boat' => 'เลือกข้อมูลเรือ', 'outbound' => 'เลือกวันและรอบขาไป', 'return' => 'เลือกวันและรอบขากลับ'][$screen],
            'originPorts' => $this->opts()->originPorts(),
            'outIslands' => $this->opts()->islandsFrom($this->outPortId),
            'retIslands' => $this->opts()->returnIslands(),
            'retPorts' => $this->opts()->portsFromIsland($this->retIslandId),
        ])->layout('components.layouts.mobile', ['title' => 'จองเรือ — เรือไปเกาะ']);
    }
}
