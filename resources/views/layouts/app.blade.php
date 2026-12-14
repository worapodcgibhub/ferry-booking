<!DOCTYPE html>
<html lang="th">@php($active ??= 'home')
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'เรือไปเกาะ — จองเรือไปเกาะออนไลน์' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50">
    <x-demo-banner />
    <x-site-header :active="$active" container="max-w-6xl" />

    {{ $slot }}

    <footer id="help" class="mt-12 border-t border-slate-200 bg-white">
        <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-6 text-sm text-slate-600 md:flex-row md:justify-between">
            <p>ช่วยเหลือ: จองแล้วโอนเงินเอง → แจ้งโอนพร้อมแนบสลิปภายในเวลาที่กำหนด → ทีมงานตรวจยอด → ยืนยันทางอีเมล
                · โอนทีหลังหรือปิดหน้าไปแล้ว <a class="font-bold text-primary underline" href="{{ route('booking.lookup') }}">ตรวจสอบการจอง / แจ้งโอนเงิน</a> ด้วยเลขอ้างอิงและเบอร์โทรหรืออีเมลที่ใช้จอง</p>
            <p class="shrink-0"><a class="underline" href="{{ route('login') }}">สำหรับเจ้าหน้าที่</a></p>
        </div>
        <x-contact-line class="mx-auto mb-4 max-w-6xl px-4" />
        <x-cover-credits />
    </footer>
</body>
</html>
