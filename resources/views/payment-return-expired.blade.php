<x-layouts.mobile title="ตรวจสถานะการชำระเงิน — เรือไปเกาะ">
    <div class="flex min-h-dvh flex-col justify-center gap-4 px-4 py-8" data-return-expired>
        <a href="{{ route('home') }}" class="flex items-center gap-2" aria-label="เรือไปเกาะ กลับหน้าแรก">
            <x-ship-logo class="size-8" />
            <span class="text-title">เรือไปเกาะ</span>
        </a>
        <h1 class="text-2xl font-bold">ตรวจสถานะการจองจากอีเมล</h1>
        <p class="rounded-card bg-slate-100 p-4">ลิงก์กลับจากแอปธนาคารนี้ใช้ได้ช่วงสั้นๆ หลังชำระเงินเท่านั้น เพื่อความปลอดภัย กรุณาเปิดลิงก์ "ดูสถานะการจอง" ในอีเมลที่เราส่งให้ หรือตรวจสอบการจองด้วยเลขจอง</p>
        <x-ui.button :href="route('booking.lookup')" block>ตรวจสอบการจอง / แจ้งโอนเงิน</x-ui.button>
    </div>
</x-layouts.mobile>
