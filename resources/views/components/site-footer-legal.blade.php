{{-- แถวล่างสุดของ footer ฝั่งลูกค้า: © ชิดซ้าย · ลิงก์เจ้าหน้าที่ชิดขวา (ตัวเล็กสีจาง) · ไม่ผูกกับ breakpoint md (ล็อกด้วยเทสต์) --}}
<div {{ $attributes->class('mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 text-xs text-slate-400') }} data-footer-legal>
    <p>© 2026 เรือไปเกาะ</p>
    <a class="underline hover:text-slate-600" href="{{ route('login') }}">สำหรับเจ้าหน้าที่</a>
</div>
