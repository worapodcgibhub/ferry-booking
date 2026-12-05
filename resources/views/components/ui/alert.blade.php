@props(['title' => null])

{{-- กล่องเตือนสีแดง (ตัวอักษร 14px) สำหรับข้อควรระวังหรือข้อผิดพลาด --}}
<div role="alert" {{ $attributes->class('flex gap-2.5 rounded-control border border-danger/25 bg-danger-50 p-3 text-warning text-danger') }}>
    <svg class="mt-0.5 size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/>
    </svg>
    <div class="min-w-0">
        @if ($title)<p class="font-bold">{{ $title }}</p>@endif
        <div>{{ $slot }}</div>
    </div>
</div>
