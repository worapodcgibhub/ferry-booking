@props([
    'title' => null,
    'variant' => 'danger', // danger (ค่าเริ่มต้น สีแดงเดิม) | warning (ส้ม) | info (ฟ้า)
])

@php
    // กล่องแจ้งเตือน (ตัวอักษร 14px) ค่าเริ่มต้นเป็นสีแดงสำหรับข้อควรระวังหรือข้อผิดพลาด
    // info ใช้แจ้งข้อมูลทั่วไปที่ไม่ใช่ข้อผิดพลาด จึงใช้ role="status" (โปรแกรมอ่านหน้าจออ่านแบบไม่ขัดจังหวะ)
    $variants = [
        'danger' => ['border-danger/25 bg-danger-50 text-danger', 'alert', 'shrink-0'],
        'warning' => ['border-orange/30 bg-orange-50 text-navy', 'alert', 'shrink-0 text-orange'],
        'info' => ['border-primary/30 bg-primary-soft text-primary', 'status', 'shrink-0'],
    ];
    $variant = array_key_exists($variant, $variants) ? $variant : 'danger';
    [$tone, $role, $iconTone] = $variants[$variant];
@endphp

<div role="{{ $role }}" data-variant="{{ $variant }}" {{ $attributes->class('flex gap-2.5 rounded-control border p-3 text-warning '.$tone) }}>
    @if ($variant === 'info')
        <svg class="mt-0.5 size-5 {{ $iconTone }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 11v5m0-8h.01"/>
        </svg>
    @else
        <svg class="mt-0.5 size-5 {{ $iconTone }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/>
        </svg>
    @endif
    <div class="min-w-0">
        @if ($title)<p class="font-bold">{{ $title }}</p>@endif
        <div>{{ $slot }}</div>
    </div>
</div>
