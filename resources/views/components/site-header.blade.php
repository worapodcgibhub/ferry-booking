@props([
    'active' => 'home',            // เมนูที่เลือกอยู่: home | reserve | lookup
    'container' => 'max-w-site',   // ความกว้างคอนเทนเนอร์ของ header (เปลือก wide = max-w-site · หน้า app ส่ง max-w-6xl เพื่อคงความกว้างเดิม)
])

{{--
    header เว็บไซต์ฝั่งลูกค้า (โลโก้ + เมนู) ตัวเดียวของทุกหน้าลูกค้า
    - ตั้งแต่ split (768px): เมนูเต็มแถวเดียว (gap-3 ช่วง split ถึงก่อน lg, gap-6 ตั้งแต่ lg) ปุ่มแฮมเบอร์เกอร์ซ่อน
    - ต่ำกว่า split: ปุ่มแฮมเบอร์เกอร์ เปิดแล้ว nav เดิมขึ้นบรรทัดสองเต็มกว้าง ดันเนื้อหาลง (ไม่ลอยทับ)
    กฎกัน E2E: nav มีชุดเดียว ลิงก์ละตัวเดียวใน DOM ตอนปิดเป็น display:none (ไม่ถูก getByRole เจอ) ห้ามทำเมนูซ้ำสองชุด
    ปิดเมนู: Esc (คืนโฟกัสที่ปุ่ม), คลิกนอก header, เลือกลิงก์ · จุดเปลี่ยนใช้ split/max-split (ตั้งที่ @theme) ไม่ผูกกับ breakpoint md (ล็อกด้วยเทสต์)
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
<header {{ $attributes->class('sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur') }} data-site-header
        x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="if (open) { open = false; $refs.menuBtn.focus() }">
    <div class="mx-auto flex {{ $container }} flex-wrap items-center justify-between px-4 py-3">
        <a href="{{ route('home') }}" class="flex items-center gap-2">
            <x-ship-logo class="h-9 w-9" />
            <span class="text-2xl font-extrabold text-navy">เรือไปเกาะ</span>
        </a>
        <button type="button" class="split:hidden" x-ref="menuBtn" aria-label="เมนู" aria-controls="site-nav" aria-expanded="false"
                :aria-expanded="open.toString()" @click="open = !open">
            <svg class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
        <nav id="site-nav" aria-label="เมนูเว็บไซต์" class="hidden gap-3 text-sm font-semibold split:flex lg:gap-6"
             :class="open && 'max-split:flex max-split:basis-[calc(100%+2rem)] max-split:flex-col max-split:-mx-4 max-split:mt-3 max-split:-mb-3 max-split:border-t max-split:px-4 max-split:py-3'">
            @foreach ($items as $key => [$href, $label])
                <a href="{{ $href }}" @click="open = false" @if ($key === $active) aria-current="page" @endif
                   @class(['whitespace-nowrap', 'text-primary split:border-b-2 split:border-primary split:pb-1' => $key === $active, 'hover:text-primary' => $key !== $active])>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
</header>
