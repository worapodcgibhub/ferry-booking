{{-- แถบ "เว็บทดลอง" แสดงเมื่อตั้ง DEMO_BANNER=true เท่านั้น (ค่าเริ่มต้นปิด) --}}
@if (config('ferry.demo_banner'))
    <div data-demo-banner class="bg-red-700 px-4 py-2 text-center text-sm font-bold leading-snug text-white" role="note">
        เว็บทดลอง ไม่มีการเก็บเงินจริง · ข้อมูลทั้งหมดเป็นตัวอย่าง
    </div>
@endif
