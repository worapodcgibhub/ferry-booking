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

    <footer class="mt-12 border-t border-slate-200 bg-white">
        <x-contact-line class="mx-auto mt-6 mb-2 max-w-6xl px-4" />
        <x-site-footer-legal />
    </footer>
</body>
</html>
