@props([
    'label',
    'name',
    'value' => null,       // ค่า Y-m-d\TH:i (ค.ศ.) ส่วนที่แสดงเป็น dd/mm/yyyy HH:mm
    'max' => null,
])

@php
    $id = 'f-'.$name;
    $error = isset($errors) ? $errors->first($name) : null;
    $shown = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value) && strtotime($value) !== false ? datetime_numeric($value).' น.' : null;
@endphp

{{-- แบบเดียวกับ x-ui.date-field: ข้อความที่เห็นเป็น dd/mm/yyyy HH:mm มี <input type="datetime-local"> โปร่งใสวางทับเต็มช่อง --}}
<div {{ $attributes->only('class') }}>
    <label for="{{ $id }}" class="mb-1.5 block font-semibold">{{ $label }}</label>
    <div class="relative">
        <input id="{{ $id }}" name="{{ $name }}" type="datetime-local" value="{{ $value }}"
               @if ($max) max="{{ $max }}" @endif
               @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
               onclick="try { this.showPicker() } catch (e) {}"
               {{ $attributes->except('class')->class('peer absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0') }}>
        <div aria-hidden="true" @class([
            'flex min-h-12 items-center gap-3 rounded-control border bg-white px-4 py-3 peer-focus-visible:ring-2',
            'border-slate-300 peer-focus-visible:border-primary peer-focus-visible:ring-primary/30' => ! $error,
            'border-danger peer-focus-visible:ring-danger/25' => $error,
        ])>
            <svg class="size-5 shrink-0 text-primary" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path stroke-linecap="round" d="M3.5 10h17M8 3v4M16 3v4"/></svg>
            <span data-datetime-display class="{{ $shown ? 'text-navy' : 'text-slate-400' }} tabular-nums">{{ $shown ?? 'เลือกวันและเวลา' }}</span>
        </div>
    </div>
    @if ($error)<p id="{{ $id }}-error" class="mt-1 text-warning text-danger">{{ $error }}</p>@endif
</div>
