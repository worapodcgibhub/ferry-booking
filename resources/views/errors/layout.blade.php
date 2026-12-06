{{--
    โครงหน้า error ภาษาไทย (ใช้ร่วมกันทุกรหัส) ไม่แสดงรายละเอียดทางเทคนิคใด ๆ
    ตัวแปร: $code, $title, $message, $primary (ปุ่มหลัก [label, href]) , $secondary (ปุ่มรอง หรือ null)
    ต้องไม่พึ่งฐานข้อมูล/session เพราะอาจถูกเรียกตอนระบบมีปัญหา
--}}
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} — เรือไปเกาะ</title>
    @if (file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css'])
    @endif
</head>
<body class="min-h-screen bg-slate-50 font-sans text-navy" style="font-family:'Prompt','Leelawadee UI',Tahoma,sans-serif">
<main class="mx-auto flex min-h-screen w-full max-w-md flex-col justify-center gap-6 px-4 py-10" data-error-page="{{ $code }}">
    <a href="{{ url('/') }}" class="flex items-center gap-2" aria-label="เรือไปเกาะ กลับหน้าแรก">
        <x-ship-logo class="h-9 w-9" />
        <span class="text-2xl font-extrabold text-navy">เรือไปเกาะ</span>
    </a>

    <section class="rounded-card bg-white p-6 text-center shadow-sm ring-1 ring-slate-200">
        <p class="text-6xl font-extrabold tracking-tight" style="color:#0558c8" aria-hidden="true">{{ $code }}</p>
        <h1 class="mt-3 text-title text-navy" style="font-size:1.25rem;font-weight:700">{{ $title }}</h1>
        <p class="mt-2 text-slate-600" style="line-height:1.6">{{ $message }}</p>

        <div class="mt-6 flex flex-col gap-3">
            <a href="{{ $primary[1] }}" class="inline-flex min-h-12 items-center justify-center rounded-control px-5 font-bold text-white focus-visible:outline-2 focus-visible:outline-offset-2"
               style="background:#0558c8;border-radius:.75rem">{{ $primary[0] }}</a>
            @if (! empty($secondary))
                <a href="{{ $secondary[1] }}" class="inline-flex min-h-12 items-center justify-center rounded-control border-2 px-5 font-bold focus-visible:outline-2 focus-visible:outline-offset-2"
                   style="border-color:#0558c8;color:#0558c8;border-radius:.75rem">{{ $secondary[0] }}</a>
            @endif
        </div>
    </section>

    <x-contact-line />
</main>
</body>
</html>
