<?php

use App\Support\ChildAgeRules;

return [
    // เวลาที่ลูกค้าต้องแจ้งโอนหลังส่งคำขอจอง (นาที)
    'hold_minutes' => (int) env('FERRY_HOLD_MINUTES', 60),
    // เวลาที่ให้กด "ชำระเงิน" บนหน้าสรุปของ /reserve (นาที) ยังไม่กันที่นั่งจนกว่าจะกด ค่าว่าง/ไม่ใช่จำนวนเต็มบวก → 5
    'payment_window_minutes' => ctype_digit($w = trim((string) env('FERRY_PAYMENT_WINDOW_MINUTES', ''))) && (int) $w > 0 ? (int) $w : 5,
    // เวลาให้ส่งหลักฐานใหม่เมื่อทีมงานแจ้งว่ายอดไม่ตรง (นาที)
    'evidence_minutes' => (int) env('FERRY_EVIDENCE_MINUTES', 1440),
    'max_passengers' => 10,
    // กฎอายุเด็ก (ปี): อายุต่ำกว่า "อายุเริ่มเก็บเงิน" ฟรี นั่งกับผู้ปกครอง, ถึง child_max_age ราคาเด็ก, มากกว่านั้นราคาผู้ใหญ่
    // "อายุเริ่มเก็บเงิน" ตั้งที่หลังบ้าน (App\Support\FerrySettings) ถ้ายังไม่ได้ตั้ง = child_free_max_age + 1
    // child_free_max_age จึงเป็นแค่ค่าเริ่มต้นของการตั้งค่านั้น (env เดิม ไม่ต้องแก้)
    // ค่าว่าง/ไม่ใช่ตัวเลข → 4 และ 11, อายุฟรีมากกว่าอายุเด็ก → ใช้ค่าเริ่มต้นทั้งคู่ (ดู App\Support\ChildAgeRules)
    'child_free_max_age' => ChildAgeRules::resolve(env('FERRY_CHILD_FREE_MAX_AGE'), env('FERRY_CHILD_MAX_AGE'))[0],
    'child_max_age' => ChildAgeRules::resolve(env('FERRY_CHILD_FREE_MAX_AGE'), env('FERRY_CHILD_MAX_AGE'))[1],
    // จองล่วงหน้าได้ไม่เกินกี่วันนับจากวันนี้ (ค่าเริ่มต้น 45 ตรงกับที่ seeder สร้างรอบเรือไว้ล่วงหน้า)
    'booking_max_advance_days' => (int) env('FERRY_BOOKING_MAX_ADVANCE_DAYS', 45),
    // บัญชีรับโอน ตั้งใน .env เท่านั้น (ห้ามใส่ค่าในไฟล์นี้) ขาดค่าใดค่าหนึ่ง = ไม่แสดงกล่องโอนเงินให้ลูกค้า
    'bank' => [
        'name' => trim((string) env('FERRY_BANK_NAME', '')),
        'account_name' => trim((string) env('FERRY_BANK_ACCOUNT_NAME', '')),
        'account_no' => trim((string) env('FERRY_BANK_ACCOUNT_NO', '')),
    ],
    'slip_max_kb' => 4096,

    // ลิงก์ LINE ของทีมงาน (https://...) ตั้งใน .env เท่านั้น ว่าง = ซ่อนกล่อง "ติดต่อสอบถาม"
    'line_url' => trim((string) env('FERRY_LINE_URL', '')),

    // แถบ "เว็บทดลอง ไม่มีการเก็บเงินจริง" บนฝั่งลูกค้า (เปิดเฉพาะเว็บเดโม: DEMO_BANNER=true)
    'demo_banner' => filter_var(env('DEMO_BANNER', false), FILTER_VALIDATE_BOOLEAN),

    // เครดิตภาพปกสาธิต (ภาพจริงจาก Wikimedia Commons) แสดงท้ายหน้าเว็บเฉพาะเกาะที่ยังใช้ภาพนี้เป็นภาพปกอยู่
    // คีย์ = cover_path ในฐานข้อมูล; ไฟล์ภาพและ CREDITS.md อยู่ที่ database/seeders/demo-images/
    'cover_credits' => [
        'covers/koh-kood.jpg' => [
            'title' => 'Ko Kut, Trat.JPG',
            'author' => 'Sry85',
            'license' => 'CC BY-SA 3.0',
            'license_url' => 'https://creativecommons.org/licenses/by-sa/3.0/',
            'source_url' => 'https://commons.wikimedia.org/wiki/File:Ko_Kut,_Trat.JPG',
        ],
        'covers/koh-mak.jpg' => [
            'title' => 'Koh Mak (island), Thailand, Sunset on the beach with palms.jpg',
            'author' => 'Vyacheslav Argenberg',
            'license' => 'CC BY 4.0',
            'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
            'source_url' => 'https://commons.wikimedia.org/wiki/File:Koh_Mak_(island),_Thailand,_Sunset_on_the_beach_with_palms.jpg',
        ],
    ],
];
