@props([
    'heading',
    'accent' => '#0558C8', // สีแถบใต้หัวอีเมล: น้ำเงิน/ส้ม/เขียวตาม CI
])
{{-- โครงอีเมลลูกค้า: ตาราง + สไตล์ inline เท่านั้น (โปรแกรมอีเมลไม่โหลด CSS ของเว็บ) ไม่โหลดฟอนต์จากภายนอก เครื่องที่ไม่มี Prompt จะใช้ Tahoma --}}
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background:#F1F5F9;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F1F5F9;">
        <tr><td align="center" style="padding:16px 8px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FFFFFF;font-family:'Prompt','Leelawadee UI',Tahoma,sans-serif;color:#14193A;font-size:15px;line-height:1.6;">
                <tr><td style="background:#14193A;padding:18px 20px;color:#FFFFFF;border-bottom:4px solid {{ $accent }};">
                    <div style="font-size:14px;color:#CBD5E1;">เรือไปเกาะ</div>
                    <div style="font-size:21px;font-weight:700;line-height:1.4;">{{ $heading }}</div>
                </td></tr>
                <tr><td style="padding:20px;">{{ $slot }}</td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
