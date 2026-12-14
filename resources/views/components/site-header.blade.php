@props([
    'active' => 'home',   // เมนูที่เลือกอยู่: home | reserve | lookup
])

{{--
    header เว็บไซต์ฝั่งลูกค้า (โลโก้ + เมนู) markup เดียวกับ header ใน layouts/app.blade.php (หน้าแรก)
    ตอนนี้ใช้กับเปลือก x-layouts.mobile แบบ wide ตั้งแต่จุดเปลี่ยน split ขึ้นไป (R1) หน้าแรกจะย้ายมาใช้คอมโพเนนต์นี้ตอนขยายความกว้าง (R3)
--}}
@php
    $items = [
        'home' => [route('home'), 'หน้าแรก'],
        'reserve' => [route('reserve'), 'จองตั๋ว'],
        'schedule' => [route('home').'#schedule', 'ตารางเรือ'],
        'ports' => [route('home').'#ports', 'ข้อมูลท่าเรือ'],
        'lookup' => [route('booking.lookup'), 'ตรวจสอบการจอง / แจ้งโอนเงิน'],
        'help' => [route('home').'#help', 'ช่วยเหลือ'],
    ];
@endphp
<header {{ $attributes->class('sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur') }} x-data="{ open: false }" data-site-header>
    <div class="mx-auto flex max-w-site items-center justify-between px-4 py-3">
        <a href="{{ route('home') }}" class="flex items-center gap-2">
            <x-ship-logo class="h-9 w-9" />
            <span class="text-2xl font-extrabold text-navy">เรือไปเกาะ</span>
        </a>
        {{-- ช่วง split ถึงก่อน lg ลดช่องไฟเมนู (gap-3) ให้ทุกข้ออยู่บรรทัดเดียว (whitespace-nowrap) ตั้งแต่ lg เป็น gap-6 เหมือนเดิม --}}
        <nav class="hidden gap-3 text-sm font-semibold md:flex lg:gap-6">
            @foreach ($items as $key => [$href, $label])
                <a href="{{ $href }}" @if ($key === $active) aria-current="page" @endif
                   @class(['whitespace-nowrap', 'border-b-2 border-primary pb-1 text-primary' => $key === $active, 'hover:text-primary' => $key !== $active])>{{ $label }}</a>
            @endforeach
        </nav>
        <button type="button" class="md:hidden" @click="open = !open" aria-label="เมนู">
            <svg class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
    </div>
    <nav x-show="open" x-cloak class="flex flex-col gap-3 border-t px-4 py-3 text-sm font-semibold md:hidden">
        @foreach ($items as [$href, $label])
            <a href="{{ $href }}">{{ $label }}</a>
        @endforeach
    </nav>
</header>
