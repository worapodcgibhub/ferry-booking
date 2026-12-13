@props([
    'title' => null,
    'wide' => false,      // true = เปลือก responsive: ต่ำกว่าจุดเปลี่ยน split เหมือนเดิมทุกอย่าง, ตั้งแต่ split ขึ้นไปมี header เว็บไซต์และกว้างถึง max-w-site
    'active' => 'reserve', // เมนูที่เลือกใน header เว็บไซต์ (เฉพาะ wide)
])

{{--
    layout มือถือของหน้าจองลูกค้า: กรอบกว้างสูงสุด 480px อยู่กึ่งกลางเมื่อเปิดบนเดสก์ท็อป
    ใช้ <x-layouts.mobile title="..."> ... <x-slot:bottomNav><x-ui.bottom-nav active="search" /></x-slot:bottomNav> </x-layouts.mobile>
    เมื่อมีแถบเมนูล่าง จะเว้นที่ด้านล่างให้เนื้อหาไม่ถูกแถบบัง
    wide (Livewire: ->layout('components.layouts.mobile', ['wide' => true])): คลาส split:* เพิ่มเฉพาะตอน wide (ต่ำกว่า split หน้าตาเดิม)
    จุดเปลี่ยน split และความกว้าง max-w-site ตั้งที่ @theme ใน resources/css/app.css ที่เดียว
--}}
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title ?? 'เรือไปเกาะ — จองเรือไปเกาะออนไลน์' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-slate-100 text-body text-navy">
    <div @class(['mx-auto w-full max-w-[480px]', 'split:max-w-none' => $wide])><x-demo-banner /></div>
    @if ($wide)
        <x-site-header :active="$active" class="hidden split:block" />
    @endif
    <div {{ $attributes->except(['wide', 'active'])->class([
        'mx-auto flex min-h-dvh w-full max-w-[480px] flex-col bg-white shadow-sm',
        'pb-20' => isset($bottomNav),
        'split:min-h-0 split:max-w-site split:bg-transparent split:px-4 split:py-6 split:shadow-none' => $wide,
    ]) }} @if ($wide) data-shell="wide" @endif>
        {{ $header ?? '' }}
        <main class="flex-1">{{ $slot }}</main>
    </div>
    {{ $bottomNav ?? '' }}
    @livewireScripts
</body>
</html>
