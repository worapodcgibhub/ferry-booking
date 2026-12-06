@php
    $heading = match ($reason) {
        'duplicate' => 'การจองยืนยันแล้ว รายการชำระซ้ำจะได้รับเงินคืน',
        'departed' => 'ได้รับเงินหลังเรือออกแล้ว ทีมงานจะตรวจสอบและติดต่อกลับ',
        'cancelled_paid' => 'การจองถูกยกเลิก ทีมงานจะคืนเงินที่ชำระแล้ว',
        default => 'ได้รับเงินแล้ว แต่ยืนยันการจองไม่ได้',
    };
    $confirmedOk = $reason === 'duplicate';
@endphp
<x-mail.shell :heading="$heading" :accent="$confirmedOk ? '#B54708' : '#D92D20'">
    <p style="margin:0 0 14px;">เรียน คุณ{{ $booking->contact_name }}<br>
        @if ($reason === 'duplicate')
            เราได้รับการชำระเงินซ้ำ <strong>{{ number_format($amount) }} บาท</strong> สำหรับเลขจอง <strong>{{ $booking->reference }}</strong>
            <strong>การจองของคุณยืนยันเรียบร้อยแล้ว ที่นั่งยังอยู่ครบ</strong>
        @elseif ($reason === 'departed')
            เราได้รับการชำระเงิน <strong>{{ number_format($amount) }} บาท</strong> สำหรับเลขจอง <strong>{{ $booking->reference }}</strong> แต่เป็นเวลาหลังเรือรอบนี้ออกเดินทางแล้ว จึงยังไม่ได้ยืนยันการจอง
        @elseif ($reason === 'cancelled_paid')
            การจอง <strong>{{ $booking->reference }}</strong> ถูกยกเลิกโดยทีมงาน และเราได้รับเงินที่คุณชำระไว้ <strong>{{ number_format($amount) }} บาท</strong> แล้ว
        @else
            เราได้รับการชำระเงิน <strong>{{ number_format($amount) }} บาท</strong> สำหรับเลขจอง <strong>{{ $booking->reference }}</strong> แล้ว
            แต่ไม่สามารถยืนยันการจองนี้ได้
        @endif
    </p>

    <div style="margin:0 0 16px;padding:14px 16px;background:{{ $confirmedOk ? '#FFFAEB' : '#FEF3F2' }};border-left:4px solid {{ $confirmedOk ? '#B54708' : '#D92D20' }};">
        <strong>
            @switch($reason)
                @case('no_seats') ที่นั่งของรอบเรือนี้เต็มแล้วก่อนที่เงินจะเข้า (การจองหมดเวลาถือที่นั่งไปแล้ว) @break
                @case('cancelled') การจองนี้ถูกยกเลิกไปแล้วก่อนที่เงินจะเข้า @break
                @case('cancelled_paid') การจองนี้ถูกยกเลิกหลังจากที่คุณชำระเงินแล้ว @break
                @case('duplicate') การจองนี้ยืนยันด้วยการชำระครั้งอื่นไปแล้ว รายการนี้จึงเป็นการชำระซ้ำ @break
                @case('departed') เรือรอบที่จองออกเดินทางแล้ว จึงไม่สามารถยืนยันที่นั่งได้ @break
                @default ข้อมูลการชำระเงินไม่ตรงกับการจอง ทีมงานต้องตรวจสอบ
            @endswitch
        </strong><br>
        @if ($reason === 'departed')
            ทีมงานจะตรวจสอบและติดต่อกลับเรื่องการคืนเงินหรือการเปลี่ยนรอบ ไม่ต้องจ่ายซ้ำ
        @elseif ($reason === 'duplicate')
            ทีมงานจะคืนเงินส่วนที่ชำระซ้ำให้คุณเต็มจำนวน ไม่ต้องทำอะไรเพิ่ม
        @else
            ทีมงานจะคืนเงินให้คุณเต็มจำนวน ไม่ต้องจ่ายซ้ำ และไม่ต้องทำอะไรเพิ่ม
        @endif
    </div>

    @if ($reason !== 'duplicate')
        <p style="margin:0 0 14px;">หากต้องการเดินทาง กรุณาจองใหม่ที่เว็บไซต์ หรือติดต่อทีมงานพร้อมแจ้งเลขจอง</p>
    @endif
    <div style="margin:0 0 8px;">
        <a href="{{ route('booking.show', $booking->access_token) }}" style="display:inline-block;padding:13px 22px;background:#0558C8;color:#FFFFFF;font-weight:700;text-decoration:none;border-radius:12px;">ดูสถานะการจอง</a>
    </div>
    @include('mail.partials.contact-line')
</x-mail.shell>
