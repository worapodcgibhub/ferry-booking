@props(['title' => null])

{{--
    layout มือถือของหน้าจองลูกค้า: กรอบกว้างสูงสุด 480px อยู่กึ่งกลางเมื่อเปิดบนเดสก์ท็อป
    ใช้ <x-layouts.mobile title="..."> ... <x-slot:bottomNav><x-ui.bottom-nav active="search" /></x-slot:bottomNav> </x-layouts.mobile>
    เมื่อมีแถบเมนูล่าง จะเว้นที่ด้านล่างให้เนื้อหาไม่ถูกแถบบัง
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
    <div class="mx-auto w-full max-w-[480px]"><x-demo-banner /></div>
    <div {{ $attributes->class(['mx-auto flex min-h-dvh w-full max-w-[480px] flex-col bg-white shadow-sm', 'pb-20' => isset($bottomNav)]) }}>
        {{ $header ?? '' }}
        <main class="flex-1">{{ $slot }}</main>
    </div>
    {{ $bottomNav ?? '' }}
    @livewireScripts
</body>
</html>
