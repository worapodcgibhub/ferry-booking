@props([
    'label',
    'name',
    'value' => null,       // ค่า ISO (Y-m-d ค.ศ.) ส่วนที่แสดงเป็น dd/mm/yyyy เช่น 20/07/2023
    'min' => null,
    'max' => null,
    'id' => null,
    'hint' => null,
    'error' => null,       // ไม่ใส่ = อ่านจาก $errors ของฟอร์มตาม name
])

@php
    $id = $id ?? 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $error = $error ?? (isset($errors) ? $errors->first($name) : null);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
    $iso = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? $value : null;
@endphp

{{--
    ช่องวันที่: ข้อความที่เห็นเป็น dd/mm/yyyy ส่วน <input type="date"> โปร่งใสวางทับเต็มช่อง
    แตะแล้วเปิดปฏิทินของเครื่อง ค่าที่ส่งเข้า wire:model เป็น ISO ค.ศ. เสมอ
--}}
<div {{ $attributes->only('class') }}>
    <label for="{{ $id }}" class="mb-1.5 block font-semibold">{{ $label }}</label>
    <div class="relative">
        <input id="{{ $id }}" name="{{ $name }}" type="date" value="{{ $iso }}"
               @if ($min) min="{{ $min }}" @endif @if ($max) max="{{ $max }}" @endif
               @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
               @if ($error) aria-invalid="true" @endif
               onclick="try { this.showPicker() } catch (e) {}"
               {{ $attributes->except('class')->class('peer absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0') }}>
        <div aria-hidden="true" @class([
            'flex min-h-12 items-center gap-3 rounded-control border bg-white px-4 py-3 text-body',
            'peer-focus-visible:ring-2',
            'border-slate-300 peer-focus-visible:border-primary peer-focus-visible:ring-primary/30' => ! $error,
            'border-danger peer-focus-visible:ring-danger/25' => $error,
        ])>
            <svg class="size-5 shrink-0 text-primary" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path stroke-linecap="round" d="M3.5 10h17M8 3v4M16 3v4"/></svg>
            <span class="{{ $iso ? 'text-navy' : 'text-slate-400' }} tabular-nums">{{ $iso ? date_numeric($iso) : 'เลือกวันที่' }}</span>
        </div>
    </div>
    @if ($hint)<p id="{{ $id }}-hint" class="mt-1 text-sm text-slate-500">{{ $hint }}</p>@endif
    @if ($error)<p id="{{ $id }}-error" class="mt-1 text-warning text-danger">{{ $error }}</p>@endif
</div>
