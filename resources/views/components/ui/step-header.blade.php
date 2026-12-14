@props([
    'step',              // ตำแหน่งขั้นปัจจุบัน (เลขที่แสดง)
    'title',             // หัวข้อหน้า
    'total' => 6,
    'backHref' => null,  // ลิงก์ย้อนกลับ (ถ้ามี)
    'tone' => null,      // สีของหน้าจอนี้ blue|green|orange|purple (ไม่ใส่ = สีตามเลขขั้นแบบเดิม)
    'tones' => null,     // สีของแต่ละตำแหน่งในแถบความคืบหน้า (array ยาวเท่า total)
])

@php
    $step = max(1, min((int) $step, (int) $total));
    // ชื่อคลาสเขียนเต็มเพื่อให้ Tailwind เห็น สีจริงตั้งที่ --color-step-n ใน app.css
    $bg = [1 => 'bg-step-1', 2 => 'bg-step-2', 3 => 'bg-step-3', 4 => 'bg-step-4', 5 => 'bg-step-5', 6 => 'bg-step-6'];
    // สีผูกกับหน้าจอ (ไม่ใช่ตำแหน่ง) เช่น เที่ยวเดียวที่ข้ามขั้นขากลับ เลขเลื่อนแต่สียังคงเดิม
    $toneBg = ['blue' => 'bg-primary', 'green' => 'bg-green', 'orange' => 'bg-orange', 'purple' => 'bg-purple'];
    $tones = is_array($tones) ? array_values($tones) : [];
    $badge = $toneBg[$tone] ?? ($bg[$step] ?? 'bg-primary');
    $segment = fn (int $i) => $toneBg[$tones[$i - 1] ?? null] ?? ($i === $step && $tone ? $badge : ($bg[$i] ?? 'bg-primary'));
@endphp

<header {{ $attributes->class('px-4 pt-4 pb-3') }}>
    <div class="flex items-center gap-3">
        @if ($backHref)
            <a href="{{ $backHref }}" class="-ml-2 inline-flex size-10 shrink-0 items-center justify-center rounded-control text-navy hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-primary" aria-label="ย้อนกลับ">
                <svg class="size-6" fill="none" stroke="currentColor" stroke-width="2.25" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 5l-7 7 7 7"/></svg>
            </a>
        @endif
        <h1 class="min-w-0 flex-1 text-title max-split:text-lg">{{ $title }}</h1>
        <span data-step="{{ $step }}" @if ($tone) data-tone="{{ $tone }}" @endif class="{{ $badge }} inline-flex shrink-0 items-center rounded-full px-3 py-1 text-sm font-bold text-white tabular-nums">
            <span class="sr-only">ขั้นตอนที่ </span>{{ $step }}/{{ $total }}
        </span>
    </div>
    {{-- แถบความคืบหน้า: ช่องที่ผ่านแล้วใช้สีของหน้าจอในตำแหน่งนั้น --}}
    <ol class="mt-3 grid gap-1" style="grid-template-columns: repeat({{ (int) $total }}, minmax(0, 1fr))" aria-hidden="true">
        @for ($i = 1; $i <= $total; $i++)
            <li class="h-1.5 rounded-full {{ $i <= $step ? $segment($i) : 'bg-slate-200' }}"></li>
        @endfor
    </ol>
</header>
