@props(['active' => 'search']) {{-- search | bookings --}}

@php
    $items = [
        'search' => ['ค้นหา', route('home'), 'M21 21l-4.35-4.35M11 18a7 7 0 100-14 7 7 0 000 14z'],
        'bookings' => ['การจอง', route('booking.lookup'), 'M4 7a2 2 0 012-2h12a2 2 0 012 2v2a2 2 0 000 4v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2a2 2 0 000-4V7zM14 5v12'],
    ];
@endphp

{{-- แถบเมนูล่างของหน้ามือถือ (ยังไม่มีเมนูโปรไฟล์) กว้างเท่ากรอบ layout มือถือ --}}
<nav aria-label="เมนูหลัก" {{ $attributes->class('fixed inset-x-0 bottom-0 z-30 mx-auto w-full max-w-[480px] border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)]') }}>
    <ul class="grid grid-cols-2">
        @foreach ($items as $key => [$label, $href, $icon])
            @php($on = $active === $key)
            <li>
                <a href="{{ $href }}" @if ($on) aria-current="page" @endif
                   class="flex min-h-14 flex-col items-center justify-center gap-0.5 text-sm font-semibold transition focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary {{ $on ? 'text-primary' : 'text-slate-500 hover:text-navy' }}">
                    <svg class="size-6" fill="none" stroke="currentColor" stroke-width="{{ $on ? 2.25 : 1.75 }}" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                    {{ $label }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
