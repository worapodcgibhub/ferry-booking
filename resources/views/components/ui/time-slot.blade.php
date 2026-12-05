@props([
    'time',                // เช่น 09:00
    'state' => 'default',  // default | selected | full
    'note' => null,        // ข้อความรอง เช่น "เหลือ 12 ที่" (ถ้า full และไม่ใส่ จะแสดง "เต็ม")
])

@php
    $full = $state === 'full';
    $selected = $state === 'selected';
    $note = $note ?? ($full ? 'เต็ม' : null);
    $classes = [
        'flex min-h-12 flex-col items-center justify-center rounded-slot border-2 px-3 py-2 text-center transition',
        'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
        'border-slot bg-slot text-white' => $selected,
        'border-slate-200 bg-white text-navy hover:border-slot' => $state === 'default',
        'cursor-not-allowed border-slate-200 bg-slate-100 text-slate-400' => $full,
    ];
@endphp

<button type="button" data-state="{{ $state }}" aria-pressed="{{ $selected ? 'true' : 'false' }}" @disabled($full) @if ($full) aria-disabled="true" @endif {{ $attributes->class($classes) }}>
    <span class="text-button tabular-nums">{{ $time }}</span>
    @if ($note)
        <span class="text-xs {{ $selected ? 'text-white/85' : ($full ? 'font-semibold' : 'text-slate-500') }}">{{ $note }}</span>
    @endif
</button>
