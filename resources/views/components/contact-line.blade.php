{{-- กล่องติดต่อสอบถามทาง LINE: แสดงเฉพาะเมื่อตั้ง FERRY_LINE_URL --}}
@php($lineUrl = \App\Support\ContactInfo::lineUrl())
@if ($lineUrl)
    <section data-contact-line {{ $attributes }}>
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-card border border-green/30 bg-green-50 p-4">
            <div class="min-w-0">
                <h2 class="font-bold text-navy">ติดต่อสอบถาม</h2>
                <p class="text-sm text-slate-600">คุยกับทีมงานทาง LINE</p>
            </div>
            <a href="{{ $lineUrl }}" target="_blank" rel="noopener"
               class="inline-flex min-h-12 items-center rounded-control bg-green px-5 font-bold text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green">ทักแชต LINE</a>
        </div>
    </section>
@endif
