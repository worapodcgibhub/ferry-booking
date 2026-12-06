<?php

namespace App\Livewire\Admin;

use App\Models\Island;
use App\Models\Port;
use App\Models\Route;
use App\Models\Trip;
use Livewire\Component;

class Routes extends Component
{
    public ?int $editingId = null;
    public bool $showForm = false;
    public ?int $originId = null;
    public ?int $destinationId = null;
    public ?int $islandId = null;
    public int $duration = 60;
    /** ราคาเด็กต่อคนต่อขา (บาท) ว่าง = เท่าราคาผู้ใหญ่ */
    public ?string $childPrice = null;
    public bool $isActive = true;
    public bool $createReverse = true;
    public ?string $flash = null;

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $r = Route::findOrFail($id);
        $this->editingId = $r->id;
        $this->originId = $r->origin_port_id;
        $this->destinationId = $r->destination_port_id;
        $this->islandId = $r->island_id;
        $this->duration = $r->duration_minutes;
        $this->childPrice = $r->child_price === null ? null : (string) $r->child_price;
        $this->isActive = $r->is_active;
        $this->createReverse = false;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->validate([
            'originId' => 'required|exists:ports,id',
            'destinationId' => 'required|exists:ports,id|different:originId',
            'islandId' => 'required|exists:islands,id',
            'duration' => 'required|integer|min:5|max:1440',
            'childPrice' => ['nullable', 'regex:/^\d{1,6}$/'],
        ], [
            'childPrice.regex' => 'ราคาเด็กต้องเป็นจำนวนเต็มบาท 0 ขึ้นไป หรือเว้นว่าง',
            'originId.required' => 'เลือกท่าต้นทาง', 'destinationId.required' => 'เลือกท่าปลายทาง',
            'destinationId.different' => 'ท่าต้นทางและปลายทางต้องไม่ซ้ำกัน', 'islandId.required' => 'เลือกเกาะที่เส้นทางนี้ให้บริการ',
        ]);

        $dup = Route::where('origin_port_id', $this->originId)->where('destination_port_id', $this->destinationId)
            ->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))->exists();
        if ($dup) {
            $this->addError('destinationId', 'มีเส้นทางนี้อยู่แล้ว');

            return;
        }

        $child = ($this->childPrice === null || trim($this->childPrice) === '') ? null : (int) $this->childPrice;
        if ($child !== null && ($adult = $this->adultPriceCeiling()) !== null && $child > $adult) {
            $this->addError('childPrice', "ราคาเด็กต้องไม่เกินราคาผู้ใหญ่ ({$adult} บาท)");

            return;
        }

        Route::updateOrCreate(['id' => $this->editingId], [
            'origin_port_id' => $this->originId, 'destination_port_id' => $this->destinationId,
            'island_id' => $this->islandId, 'duration_minutes' => $this->duration, 'is_active' => $this->isActive, 'child_price' => $child,
        ]);

        if (! $this->editingId && $this->createReverse) {
            Route::firstOrCreate(
                ['origin_port_id' => $this->destinationId, 'destination_port_id' => $this->originId],
                ['island_id' => $this->islandId, 'duration_minutes' => $this->duration, 'is_active' => $this->isActive, 'child_price' => $child],
            );
        }

        $this->flash = 'บันทึกเส้นทางแล้ว';
        $this->resetForm();
    }

    /** ราคาผู้ใหญ่ต่ำสุดของเที่ยวที่ยังไม่ออกและยังไม่ปิดของเส้นทางนี้ (ไม่มีเที่ยว = ไม่จำกัด) */
    private function adultPriceCeiling(): ?int
    {
        if (! $this->editingId) {
            return null;
        }
        $min = Trip::where('route_id', $this->editingId)->where('status', 'open')->where('departs_at', '>', now())->min('price');

        return $min === null ? null : (int) $min;
    }

    public function resetForm(): void
    {
        $this->reset('editingId', 'showForm', 'originId', 'destinationId', 'islandId', 'childPrice');
        $this->duration = 60;
        $this->isActive = true;
        $this->createReverse = true;
        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.admin.routes', [
            'routes' => Route::with('origin', 'destination', 'island')->orderByDesc('is_active')->orderBy('island_id')->orderBy('id')->get(),
            'ports' => Port::orderBy('name')->get(),
            'islands' => Island::orderBy('name')->get(),
        ])->layout('layouts::admin', ['title' => 'เส้นทาง']);
    }
}
