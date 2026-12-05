@props([
    'label',
    'name',
    'options' => [],       // [value => ข้อความ]
    'selected' => null,
    'placeholder' => null, // แสดงเป็นตัวเลือกแรกที่เลือกไม่ได้ (เช่น เมื่อไม่มีตัวเลือก)
    'id' => null,
    'hint' => null,
    'error' => null,       // ไม่ใส่ = อ่านจาก $errors ของฟอร์มตาม name
])

@php
    $id = $id ?? 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $error = $error ?? (isset($errors) ? $errors->first($name) : null);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp

{{-- dropdown: class ไปที่กรอบนอก ส่วน attribute อื่น (wire:model, disabled ...) ไปที่ select --}}
<div {{ $attributes->only('class') }}>
    <label for="{{ $id }}" class="mb-1.5 block font-semibold">{{ $label }}</label>
    <div class="relative">
        <select id="{{ $id }}" name="{{ $name }}"
                @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
                @if ($error) aria-invalid="true" @endif
                {{ $attributes->except('class')->class([
                    'block min-h-12 w-full appearance-none rounded-control border bg-white py-3 pr-11 pl-4 text-body text-navy',
                    'focus:outline-none focus:ring-2 disabled:bg-slate-100 disabled:text-slate-400',
                    'border-slate-300 focus:border-primary focus:ring-primary/30' => ! $error,
                    'border-danger focus:border-danger focus:ring-danger/25' => $error,
                ]) }}>
            @if ($placeholder)<option value="" disabled @selected($selected === null || $selected === '')>{{ $placeholder }}</option>@endif
            @foreach ($options as $value => $text)
                <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $text }}</option>
            @endforeach
        </select>
        <svg class="pointer-events-none absolute top-1/2 right-4 size-5 -translate-y-1/2 text-primary" fill="none" stroke="currentColor" stroke-width="2.25" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
    </div>
    @if ($hint)<p id="{{ $id }}-hint" class="mt-1 text-sm text-slate-500">{{ $hint }}</p>@endif
    @if ($error)<p id="{{ $id }}-error" class="mt-1 text-warning text-danger">{{ $error }}</p>@endif
</div>
