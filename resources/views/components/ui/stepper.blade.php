@props([
    'label',          // เช่น ผู้ใหญ่
    'hint' => null,   // ข้อความรอง เช่น อายุ 12 ปีขึ้นไป
    'value' => 0,
    'min' => 0,
    'max' => 10,
    'name' => null,   // ถ้าใส่ จะมี input hidden ไว้ส่งฟอร์ม
])

{{--
    ตัวนับจำนวน +/- ใช้ Alpine ภายในตัว และรองรับ wire:model / x-model ผ่าน x-modelable
    ตัวอย่าง: <x-ui.stepper label="ผู้ใหญ่" wire:model.live="adults" :min="1" :max="9" />
--}}
<div x-data="{ value: {{ (int) $value }}, min: {{ (int) $min }}, max: {{ (int) $max }} }" x-modelable="value"
     {{ $attributes->class('flex items-center justify-between gap-4 py-2') }}>
    <div class="min-w-0">
        <div class="font-semibold">{{ $label }}</div>
        @if ($hint)<div class="text-sm text-slate-500">{{ $hint }}</div>@endif
    </div>
    <div class="flex shrink-0 items-center gap-1">
        <button type="button" @click="value = Math.max(min, value - 1)" :disabled="value <= min" @disabled($value <= $min)
                class="inline-flex size-11 items-center justify-center rounded-slot border-2 border-primary text-primary transition hover:bg-primary-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:border-slate-200 disabled:text-slate-300 disabled:hover:bg-transparent"
                aria-label="ลดจำนวน{{ $label }}">
            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M5 12h14"/></svg>
        </button>
        <output class="w-10 text-center text-button tabular-nums" x-text="value" aria-live="polite">{{ (int) $value }}</output>
        <button type="button" @click="value = Math.min(max, value + 1)" :disabled="value >= max" @disabled($value >= $max)
                class="inline-flex size-11 items-center justify-center rounded-slot bg-primary text-white transition hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:bg-slate-200 disabled:text-slate-400"
                aria-label="เพิ่มจำนวน{{ $label }}">
            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
        </button>
    </div>
    @if ($name)<input type="hidden" name="{{ $name }}" :value="value" value="{{ (int) $value }}">@endif
</div>
