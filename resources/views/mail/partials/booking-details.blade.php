{{-- เลขจอง เที่ยวเรือแต่ละขา ผู้จอง และยอดรวม ใช้ร่วมกันทุกอีเมลการจอง รับ $booking --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E2E8F0;border-radius:12px;margin:0 0 16px;">
    <tr><td style="padding:14px 16px;border-bottom:1px dashed #CBD5E1;">
        <div style="font-size:13px;color:#64748B;">เลขจอง</div>
        <div style="font-size:26px;font-weight:700;color:#0558C8;letter-spacing:1px;">{{ $booking->reference }}</div>
    </td></tr>
    @foreach ($booking->legs as $leg)
        @php($route = $leg->trip->route)
        <tr><td style="padding:14px 16px;border-bottom:1px dashed #CBD5E1;">
            <div style="font-weight:700;color:#0558C8;">{{ $leg->direction === 'return' ? 'ขากลับ' : 'ขาไป' }} {{ thai_date($leg->trip->departs_at) }}</div>
            <div>ออก <strong>{{ $leg->trip->departs_at->format('H:i') }} น.</strong> จาก {{ $route->origin->name }}</div>
            <div>ถึง <strong>{{ $leg->trip->arrives_at->format('H:i') }} น.</strong> ที่ {{ $route->destination->name }}</div>
            @if ($route->origin->boarding_point)<div style="color:#475569;">จุดขึ้นเรือ: {{ $route->origin->boarding_point }}</div>@endif
            <div style="margin-top:8px;font-size:13px;color:#475569;">
                @foreach ($leg->priceLines() as $line)
                    <div>{{ $line['label'] }} {{ $line['count'] }} × {{ number_format($line['unit']) }} = {{ number_format($line['amount']) }} บาท</div>
                @endforeach
                <div style="font-weight:600;color:#14193A;">รวมขานี้ {{ number_format($leg->amount) }} บาท</div>
            </div>
        </td></tr>
    @endforeach
    <tr><td style="padding:14px 16px;background:#EAF2FD;border-radius:0 0 11px 11px;">
        <div>ผู้โดยสาร {{ $booking->passengers }} คน</div>
        <div style="font-size:20px;font-weight:700;color:#0558C8;">ยอดรวม {{ number_format($booking->total_amount) }} บาท</div>
    </td></tr>
</table>

<div style="margin:0 0 16px;">
    <div style="font-weight:700;">ผู้จอง</div>
    <div>{{ $booking->contact_name }}</div>
    <div>โทร {{ $booking->contact_phone }}</div>
    <div style="word-break:break-all;">อีเมล {{ $booking->contact_email }}</div>
</div>
