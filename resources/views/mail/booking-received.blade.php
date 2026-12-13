@php($bank = \App\Support\ContactInfo::bank())
<x-mail.shell heading="รับคำขอจองเรือแล้ว" accent="#F4720C">
    <p style="margin:0 0 14px;">เรียน คุณ{{ $booking->contact_name }}<br>เรากันที่นั่งไว้ให้แล้ว การจองจะยืนยันหลังทีมงานตรวจยอดเงินของคุณ</p>

    <div style="margin:0 0 16px;padding:14px 16px;background:#FFF1E6;border-left:4px solid #F4720C;">
        <strong>กรุณาแจ้งโอนและแนบสลิปก่อน {{ datetime_numeric($booking->expires_at) }} น.</strong><br>
        หลังจากนั้นระบบจะคืนที่นั่งและต้องจองใหม่
    </div>

    @include('mail.partials.booking-details', ['booking' => $booking])

    <div style="margin:0 0 16px;">
        <div style="font-weight:700;">วิธีชำระเงิน</div>
        <div>โอนเงินผ่านธนาคาร ยอดที่ต้องโอน <strong>{{ number_format($booking->total_amount) }} บาท</strong> แล้วแนบสลิปที่หน้าสถานะการจอง</div>
        @if ($bank)
            <div style="margin-top:8px;padding:12px 16px;border:2px solid #0558C8;border-radius:12px;">
                <div>ธนาคาร: <strong>{{ $bank['name'] }}</strong></div>
                <div>ชื่อบัญชี: <strong>{{ $bank['account_name'] }}</strong></div>
                <div>เลขบัญชี: <strong style="font-size:19px;">{{ $bank['account_no'] }}</strong></div>
            </div>
        @else
            <div style="margin-top:8px;">ติดต่อร้านเพื่อรับเลขบัญชีก่อนโอนเงิน</div>
        @endif
    </div>

    <div style="margin:0 0 8px;">
        <a href="{{ route('booking.show', $booking->access_token) }}" style="display:inline-block;padding:13px 22px;background:#F4720C;color:#FFFFFF;font-weight:700;text-decoration:none;border-radius:12px;">เปิดหน้าสถานะและแนบสลิป</a>
    </div>
    <p style="margin:0 0 14px;font-size:13px;">ถ้าโอนทีหลัง ให้กลับมาที่ลิงก์นี้ภายใน {{ datetime_numeric($booking->expires_at) }} น.<br>
        <a href="{{ route('booking.show', $booking->access_token) }}" style="color:#0558C8;word-break:break-all;">{{ route('booking.show', $booking->access_token) }}</a></p>
    @include('mail.partials.contact-line')
    <p style="margin:0;font-size:12px;color:#64748B;">ลิงก์นี้เป็นของคุณคนเดียว อย่าแชร์ให้ผู้อื่น หากลิงก์หาย ค้นหาได้ที่
        <a href="{{ route('booking.lookup') }}" style="color:#0558C8;word-break:break-all;">{{ route('booking.lookup') }}</a> ด้วยเลขจองกับเบอร์โทรหรืออีเมลที่ใช้จอง</p>
</x-mail.shell>
