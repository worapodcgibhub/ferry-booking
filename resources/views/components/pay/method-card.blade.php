@props([
    'number',               // ลำดับการ์ด 1, 2, 3
    'title',
    'group',                // data-group ใช้ในเทสต์และ E2E
    'current' => false,     // true = วิธีนี้กำลังรอผลอยู่ (ขอบเน้น)
    'icon' => null,         // URL ไอคอนข้างหัวข้อ (เช่น PromptPay) แสดง 48px
    'iconAlt' => '',
])

{{-- การ์ดวิธีชำระเงินหนึ่งวิธีบนหน้าชำระเงิน (เรียงลงมา ไม่ใช้แท็บ) แสดงผลอย่างเดียว --}}
<section data-group="{{ $group }}" aria-labelledby="pay-{{ $group }}-title"
    {{ $attributes->class(['space-y-3 rounded-card bg-white p-4', 'border-2 border-primary' => $current, 'border border-slate-200' => ! $current]) }}>
    <h2 id="pay-{{ $group }}-title" class="flex items-center gap-2 text-title">
        <span class="inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-white tabular-nums" aria-hidden="true">{{ $number }}</span>
        @if ($icon)
            <img src="{{ $icon }}" alt="{{ $iconAlt }}" width="48" height="48" class="size-12 shrink-0" data-card-icon>
        @endif
        <span>{{ $title }}</span>
    </h2>
    {{ $slot }}
</section>
