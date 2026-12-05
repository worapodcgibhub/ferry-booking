@props([
    'time' => '15:00',                 // ข้อความเวลาคงที่ (ใช้เมื่อไม่ส่ง seconds เช่นใน styleguide)
    'seconds' => null,                 // วินาทีที่เหลือจากเซิร์ฟเวอร์: นับถอยหลังในเบราว์เซอร์ ถึง 0 แล้วขอให้เซิร์ฟเวอร์ render ใหม่
    'label' => 'ชำระเงินภายใน',
    'note' => null,                    // เช่น หากเกินเวลา ระบบจะคืนที่นั่ง
])

@php
    $format = fn (int $s) => sprintf('%02d:%02d', intdiv($s, 60), $s % 60);
@endphp

{{--
    กล่องนับถอยหลังสีส้ม ตัวเลขในเบราว์เซอร์แสดงผลอย่างเดียว เวลาจริงตัดสินที่เซิร์ฟเวอร์เสมอ
    ถึง 0 แล้วเรียก $wire.$refresh() ให้เซิร์ฟเวอร์ render สถานะหมดเวลา
--}}
<div {{ $attributes->class('rounded-card border border-orange/30 bg-orange-50 p-4') }}
     @if ($seconds !== null)
         data-seconds="{{ $seconds }}"
         x-data="{
             left: {{ (int) $seconds }},
             end: Date.now() + {{ (int) $seconds }} * 1000,
             timer: null,
             get text() { return String(Math.floor(this.left / 60)).padStart(2, '0') + ':' + String(this.left % 60).padStart(2, '0') },
             init() {
                 if (this.left <= 0) return;
                 this.timer = setInterval(() => {
                     this.left = Math.max(0, Math.round((this.end - Date.now()) / 1000));
                     if (this.left === 0) { clearInterval(this.timer); $wire.$refresh(); }
                 }, 1000);
             },
             destroy() { clearInterval(this.timer) },
         }"
     @endif>
    <div class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-2 font-semibold text-navy">
            <svg class="size-5 shrink-0 text-orange" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path stroke-linecap="round" d="M12 9v4l2.5 2M9 2h6"/></svg>
            {{ $label }}
        </div>
        @if ($seconds !== null)
            <span role="timer" aria-live="off" class="text-2xl font-bold text-orange tabular-nums" x-text="text">{{ $format((int) $seconds) }}</span>
        @else
            <span role="timer" class="text-2xl font-bold text-orange tabular-nums">{{ $time }}</span>
        @endif
    </div>
    @if ($note)<p class="mt-1.5 text-warning text-slate-600">{{ $note }}</p>@endif
</div>
