@props([
    'label',
    'name',
    'type' => 'text',
    'id' => null,
    'hint' => null,
    'error' => null,       // ไม่ใส่ = อ่านจาก $errors ของฟอร์มตาม name
    'required' => false,
    'phrases' => false,    // true = ข้อความ error ตัดบรรทัดได้เฉพาะที่ช่องว่างปกติ (แต่ละวลีเป็น inline-block ไม่ถูกตัดกลางวลี)
])

@php
    $id = $id ?? 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $error = $error ?? (isset($errors) ? $errors->first($name) : null);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
    // ผูกกับ wire:model: พอผู้ใช้แก้ค่า (ยังไม่ส่งไปเซิร์ฟเวอร์) ข้อความ error และกรอบแดงหายทันทีฝั่งเบราว์เซอร์
    $wireTarget = $attributes->wire('model')->value();
@endphp

{{-- ช่องกรอก: class ไปที่กรอบนอก ส่วน attribute อื่น (wire:model, autocomplete, inputmode ...) ไปที่ input --}}
<div {{ $attributes->only('class') }}>
    <label for="{{ $id }}" class="mb-1.5 block font-semibold">
        {{ $label }}@if ($required)<span class="text-danger" aria-hidden="true"> *</span>@endif
    </label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" @required($required)
           @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
           @if ($error) aria-invalid="true" @endif
           @if ($error && $wireTarget) wire:dirty.class.remove="border-danger focus:border-danger focus:ring-danger/25" wire:dirty.class="border-slate-300 focus:border-primary focus:ring-primary/30" wire:target="{{ $wireTarget }}" @endif
           {{ $attributes->except('class')->class([
               'block min-h-12 w-full rounded-control border bg-white px-4 py-3 text-body text-navy placeholder:text-slate-400',
               'focus:outline-none focus:ring-2',
               'border-slate-300 focus:border-primary focus:ring-primary/30' => ! $error,
               'border-danger focus:border-danger focus:ring-danger/25' => $error,
           ]) }}>
    @if ($hint)<p id="{{ $id }}-hint" class="mt-1 text-sm text-slate-500">{{ $hint }}</p>@endif
    @if ($error)<p id="{{ $id }}-error" @if ($wireTarget) wire:dirty.remove wire:target="{{ $wireTarget }}" @endif class="mt-1 text-warning text-danger">@if ($phrases){!! collect(explode(' ', $error))->map(fn ($p) => '<span class="inline-block">'.e($p).'</span>')->join(' ') !!}@else{{ $error }}@endif</p>@endif
</div>
