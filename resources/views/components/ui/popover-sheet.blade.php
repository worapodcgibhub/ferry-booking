@props([
    'label' => '',          // ชื่อกล่องสำหรับ screen reader (aria-label)
    'width' => 'md:w-80',   // ความกว้างบน desktop (คลาส Tailwind)
    'confirm' => null,      // ข้อความปุ่มปิดแบบหลัก (สีน้ำเงิน เต็มความกว้าง ทุกขนาดจอ) ไม่ใส่ = ปุ่ม "ปิด" เฉพาะมือถือ
    'align' => 'start',     // start = ชิดซ้ายของปุ่มทุกขนาด · end-tablet = ชิดขวาของปุ่มช่วง md ถึงก่อน lg (ปุ่มอยู่ครึ่งขวาของจอแท็บเล็ต กล่องกว้างกว่าปุ่มจะล้นขอบจอ) lg ขึ้นไปชิดซ้ายเหมือน start
])
{{--
    เปลือกกล่องเลื่อนเปิด: desktop (md ขึ้นไป) = popover ใต้ปุ่ม, มือถือ = bottom sheet พร้อมฉากหลังมืดและปุ่ม "ปิด" (หรือปุ่ม "ยืนยัน" ถ้าส่ง confirm)
    ใช้ภายในองค์ประกอบ Alpine ที่มีตัวแปร `open` (boolean) และ x-ref="trigger" บนปุ่มที่เปิด (ใช้คืนโฟกัสเมื่อปิด)
    ตัวแม่ต้องครอบด้วย class="relative" และ @click.outside="open = false"
    ใช้ร่วมกันระหว่าง x-ui.date-picker และตัวเลือกผู้โดยสาร (H4)
--}}
<div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-slate-900/40 md:hidden" @click="open = false" aria-hidden="true"></div>
<div x-show="open" x-cloak x-transition.opacity role="dialog" aria-label="{{ $label }}"
     @keydown.escape.window="if (open) { open = false; $refs.trigger && $refs.trigger.focus() }"
     x-effect="document.body.classList.toggle('overflow-hidden', open && window.innerWidth < 768)"
     {{ $attributes->class([
         'fixed inset-x-0 bottom-0 z-50 max-h-[90vh] overflow-y-auto rounded-t-2xl bg-white p-4 pb-6 shadow-2xl',
         'md:absolute md:inset-x-auto md:bottom-auto md:top-full md:mt-2 md:max-h-none md:overflow-visible md:rounded-card md:border md:border-slate-200 md:p-3 md:pb-3 md:shadow-xl',
         'md:left-0' => $align !== 'end-tablet',
         'md:right-0 lg:right-auto lg:left-0' => $align === 'end-tablet',
         $width,
     ]) }}>
    {{ $slot }}
    {{-- ปุ่มปิดอย่างเดียว ไม่ส่งคำขอและไม่เปลี่ยนสถานะ (ค่าที่เลือกส่งเข้า Livewire ทันทีอยู่แล้ว) --}}
    @if ($confirm)
        <button type="button" data-sheet-confirm @click="open = false; $refs.trigger && $refs.trigger.focus()"
                class="btn-primary mt-3 w-full py-3">{{ $confirm }}</button>
    @else
        <button type="button" @click="open = false; $refs.trigger && $refs.trigger.focus()"
                class="mt-3 w-full rounded-control border border-slate-300 py-3 font-bold text-navy hover:bg-sea-50 md:hidden">ปิด</button>
    @endif
</div>
