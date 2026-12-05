@props([
    'time' => '15:00',                 // ข้อความเวลาที่เหลือ (ยังเป็นค่าคงที่ ยังไม่มีตรรกะนับถอยหลัง)
    'label' => 'ชำระเงินภายใน',
    'note' => null,                    // เช่น หากเกินเวลา ระบบจะคืนที่นั่ง
])

{{-- กล่องนับถอยหลังสีส้ม (หน้าตาอย่างเดียว ตรรกะนับเวลาจะใส่ในขั้นถัดไป) --}}
<div {{ $attributes->class('rounded-card border border-orange/30 bg-orange-50 p-4') }}>
    <div class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-2 font-semibold text-navy">
            <svg class="size-5 shrink-0 text-orange" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path stroke-linecap="round" d="M12 9v4l2.5 2M9 2h6"/></svg>
            {{ $label }}
        </div>
        <span role="timer" class="text-2xl font-bold text-orange tabular-nums">{{ $time }}</span>
    </div>
    @if ($note)<p class="mt-1.5 text-warning text-slate-600">{{ $note }}</p>@endif
</div>
