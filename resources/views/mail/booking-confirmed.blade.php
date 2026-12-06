<x-mail.shell heading="ยืนยันการจองเรือเรียบร้อยแล้ว" accent="#0C9474">
    <p style="margin:0 0 14px;">เรียน คุณ{{ $booking->contact_name }}<br>{{ $online ? 'ได้รับการชำระเงินออนไลน์ของคุณแล้ว และยืนยันการจองเรียบร้อย' : 'ทีมงานตรวจยอดและยืนยันการจองของคุณแล้ว' }}</p>

    <div style="margin:0 0 16px;padding:14px 16px;background:#E7F6F1;border-left:4px solid #0C9474;">
        <strong>กรุณามาถึงท่าก่อนเรือออกอย่างน้อย 30 นาที</strong><br>แล้วแจ้งเลขจองกับเจ้าหน้าที่
    </div>

    @include('mail.partials.booking-details', ['booking' => $booking])

    <div style="margin:0 0 16px;">
        <div style="font-weight:700;">วิธีชำระเงิน</div>
        <div>{{ $online ? 'ชำระเงินออนไลน์' : 'โอนเงินผ่านธนาคาร' }} <strong style="color:#0C9474;">{{ $online ? 'ชำระแล้ว' : 'ตรวจยอดแล้ว' }}</strong> {{ $online ? 'ไม่ต้องชำระเพิ่ม' : 'ไม่ต้องโอนเพิ่ม' }}</div>
    </div>

    <div style="margin:0 0 8px;">
        <a href="{{ route('booking.show', $booking->access_token) }}" style="display:inline-block;padding:13px 22px;background:#0558C8;color:#FFFFFF;font-weight:700;text-decoration:none;border-radius:12px;">ดูการจองของคุณ</a>
    </div>
    @include('mail.partials.contact-line')
    <p style="margin:0;font-size:12px;color:#64748B;">ลิงก์นี้เป็นของคุณคนเดียว อย่าแชร์ให้ผู้อื่น<br>
        <a href="{{ route('booking.show', $booking->access_token) }}" style="color:#0558C8;word-break:break-all;">{{ route('booking.show', $booking->access_token) }}</a></p>
</x-mail.shell>
