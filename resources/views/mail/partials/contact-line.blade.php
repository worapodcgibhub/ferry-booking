@php($lineUrl = \App\Support\ContactInfo::lineUrl())
@if ($lineUrl)
    <div style="margin:14px 0;padding:12px 16px;background:#E7F6F1;border-radius:12px;">
        <strong>ติดต่อสอบถาม</strong><br>
        ทักแชตทีมงานทาง LINE: <a href="{{ $lineUrl }}" style="color:#0558C8;word-break:break-all;">{{ $lineUrl }}</a>
    </div>
@endif
