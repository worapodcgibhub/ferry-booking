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
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur" x-data="{ open: false }">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
            <a href="{{ route('home') }}" class="flex items-center gap-2">
                <x-ship-logo class="h-9 w-9" />
                <span class="text-2xl font-extrabold text-navy">เรือไปเกาะ</span>
            </a>
            <nav class="hidden gap-6 text-sm font-semibold md:flex">
                <a href="{{ route('home') }}" @if ($active === 'home') aria-current="page" @endif @class(['border-b-2 border-primary pb-1 text-primary' => $active === 'home', 'hover:text-primary' => $active !== 'home'])>หน้าแรก</a>
                <a href="{{ route('reserve') }}" class="hover:text-primary">จองตั๋ว</a>
                <a href="{{ route('home') }}#schedule" class="hover:text-primary">ตารางเรือ</a>
                <a href="{{ route('home') }}#ports" class="hover:text-primary">ข้อมูลท่าเรือ</a>
                <a href="{{ route('booking.lookup') }}" @if ($active === 'lookup') aria-current="page" @endif @class(['border-b-2 border-primary pb-1 text-primary' => $active === 'lookup', 'hover:text-primary' => $active !== 'lookup'])>ตรวจสอบการจอง / แจ้งโอนเงิน</a>
                <a href="{{ route('home') }}#help" class="hover:text-primary">ช่วยเหลือ</a>
            </nav>
            <button class="md:hidden" @click="open = !open" aria-label="เมนู">
                <svg class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
        </div>
        <nav x-show="open" x-cloak class="flex flex-col gap-3 border-t px-4 py-3 text-sm font-semibold md:hidden">
            <a href="{{ route('home') }}">หน้าแรก</a>
            <a href="{{ route('reserve') }}">จองตั๋ว</a>
            <a href="{{ route('home') }}#schedule">ตารางเรือ</a>
            <a href="{{ route('home') }}#ports">ข้อมูลท่าเรือ</a>
            <a href="{{ route('booking.lookup') }}">ตรวจสอบการจอง / แจ้งโอนเงิน</a>
            <a href="{{ route('home') }}#help">ช่วยเหลือ</a>
        </nav>
    </header>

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
