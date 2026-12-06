<x-mail.shell heading="ได้รับเงินแล้ว แต่ยืนยันการจองไม่ได้" accent="#D92D20">
    <p style="margin:0 0 14px;">เรียน คุณ{{ $booking->contact_name }}<br>
        เราได้รับการชำระเงิน <strong>{{ number_format($amount) }} บาท</strong> สำหรับเลขจอง <strong>{{ $booking->reference }}</strong> แล้ว
        แต่ไม่สามารถยืนยันการจองนี้ได้</p>

    <div style="margin:0 0 16px;padding:14px 16px;background:#FEF3F2;border-left:4px solid #D92D20;">
        <strong>
            @switch($reason)
                @case('no_seats') ที่นั่งของรอบเรือนี้เต็มแล้วก่อนที่เงินจะเข้า (การจองหมดเวลาถือที่นั่งไปแล้ว) @break
                @case('cancelled') การจองนี้ถูกยกเลิกไปแล้วก่อนที่เงินจะเข้า @break
                @case('duplicate') การจองนี้ยืนยันด้วยการชำระครั้งอื่นไปแล้ว รายการนี้จึงเป็นการชำระซ้ำ @break
                @default ข้อมูลการชำระเงินไม่ตรงกับการจอง ทีมงานต้องตรวจสอบ
            @endswitch
        </strong><br>
        ทีมงานจะคืนเงินให้คุณเต็มจำนวน ไม่ต้องจ่ายซ้ำ และไม่ต้องทำอะไรเพิ่ม
    </div>

    <p style="margin:0 0 14px;">หากต้องการเดินทาง กรุณาจองใหม่ที่เว็บไซต์ หรือติดต่อทีมงานพร้อมแจ้งเลขจอง</p>
    <div style="margin:0 0 8px;">
        <a href="{{ route('booking.show', $booking->access_token) }}" style="display:inline-block;padding:13px 22px;background:#0558C8;color:#FFFFFF;font-weight:700;text-decoration:none;border-radius:12px;">ดูสถานะการจอง</a>
    </div>
    @include('mail.partials.contact-line')
</x-mail.shell>
