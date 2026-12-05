@props([
    'variant' => 'primary', // primary | orange | outline
    'href' => null,         // ถ้ามี = ลิงก์ <a>, ไม่มี = <button>
    'type' => 'button',
    'block' => false,       // true = เต็มความกว้าง
])

@php
    $variants = [
        'primary' => 'bg-primary text-white hover:bg-primary-hover',
        'orange' => 'bg-orange text-white hover:bg-orange-hover',
        'outline' => 'border-2 border-primary bg-white text-primary hover:bg-primary-50',
    ];
    $classes = [
        'inline-flex min-h-12 items-center justify-center gap-2 rounded-control px-5 py-3 text-button transition',
        'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
        'disabled:cursor-not-allowed disabled:opacity-50',
        $variants[$variant] ?? $variants['primary'],
        'w-full' => $block,
    ];
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
