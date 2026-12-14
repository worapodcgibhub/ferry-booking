<x-layouts.mobile title="ตรวจสถานะการชำระเงิน — เรือไปเกาะ" :wide="true" active="lookup">
    {{-- ต่ำกว่า split: เหมือนเดิมทุกพิกเซล (เต็มจอในกรอบมือถือ) · ตั้งแต่ split: เป็นการ์ดกลางจอ max-w-xl ใต้ header เว็บไซต์ (โลโก้ของหน้าซ่อน เพราะ header มีให้แล้ว) --}}
    <div class="flex min-h-dvh flex-col justify-center gap-4 px-4 py-8 split:mx-auto split:mt-6 split:min-h-0 split:w-full split:max-w-xl split:rounded-card split:border split:border-slate-200 split:bg-white split:p-8 split:shadow-sm" data-return-expired>
        <a href="{{ route('home') }}" class="flex items-center gap-2 split:hidden" aria-label="เรือไปเกาะ กลับหน้าแรก">
            <x-ship-logo class="size-8" />
            <span class="text-title">เรือไปเกาะ</span>
        </a>
        <h1 class="text-2xl font-bold">ตรวจสถานะการจองจากอีเมล</h1>
        <p class="rounded-card bg-slate-100 p-4">ลิงก์กลับจากแอปธนาคารนี้ใช้ได้ช่วงสั้นๆ หลังชำระเงินเท่านั้น เพื่อความปลอดภัย กรุณาเปิดลิงก์ "ดูสถานะการจอง" ในอีเมลที่เราส่งให้ หรือตรวจสอบการจองด้วยเลขจอง</p>
        <x-ui.button :href="route('booking.lookup')" block>ตรวจสอบการจอง / แจ้งโอนเงิน</x-ui.button>
    </div>
</x-layouts.mobile>
