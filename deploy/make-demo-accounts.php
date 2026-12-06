<?php

/**
 * สร้างคำสั่ง SQL สำหรับบัญชีเดโม 2 บัญชี (เจ้าของ 1 / เจ้าหน้าที่ 1) ให้วางใน phpMyAdmin (แท็บ SQL) เอง
 * ใช้ได้ทั้งบนเครื่องและเตรียมสำหรับโฮสต์ที่ไม่มี artisan: php deploy/make-demo-accounts.php
 *
 * - ถามรหัสผ่านตอนรัน (ขั้นต่ำ 8 ตัวอักษร) ไม่เก็บรหัสลงไฟล์ใดๆ และไม่รับรหัสทางอาร์กิวเมนต์
 * - ผลลัพธ์มีเฉพาะ bcrypt hash ($2y$12$...) ไม่มีรหัสผ่านจริง
 * - อีเมลเริ่มต้น owner.demo@example.invalid / staff.demo@example.invalid (กด Enter เพื่อใช้ค่าเริ่มต้น หรือพิมพ์อีเมลที่ต้องการ)
 * - ก่อนเปิดใช้งานจริงลบบัญชีเดโมด้วยคำสั่ง DELETE ที่สคริปต์พิมพ์ให้ท้ายผลลัพธ์
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

$ask = function (string $label, string $default = ''): string {
    fwrite(STDOUT, $label.($default !== '' ? " [$default]" : '').': ');
    $v = rtrim((string) fgets(STDIN), "\r\n");

    return $v === '' ? $default : $v;
};

$accounts = [];
foreach ([['owner', 'เจ้าของ (สาธิต)', 'owner.demo@example.invalid'], ['staff', 'เจ้าหน้าที่ (สาธิต)', 'staff.demo@example.invalid']] as [$role, $name, $email]) {
    $e = $ask("อีเมลบัญชี {$role}", $email);
    if (! filter_var($e, FILTER_VALIDATE_EMAIL) || str_contains($e, "'")) {
        fwrite(STDERR, "อีเมลไม่ถูกต้อง\n");
        exit(1);
    }
    $pw = $ask("รหัสผ่านบัญชี {$role} (อย่างน้อย 8 ตัวอักษร)");
    if (mb_strlen($pw) < 8) {
        fwrite(STDERR, "รหัสผ่านสั้นเกินไป\n");
        exit(1);
    }
    $accounts[] = [$name, $e, $role, password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12])];
}

fwrite(STDOUT, "\n-- วางใน phpMyAdmin > SQL (ตาราง users ต้องว่างจากอีเมลเหล่านี้ก่อน)\n");
fwrite(STDOUT, "INSERT INTO users (name, email, role, password, created_at, updated_at) VALUES\n");
fwrite(STDOUT, implode(",\n", array_map(fn ($a) => "('{$a[0]}', '{$a[1]}', '{$a[2]}', '{$a[3]}', NOW(), NOW())", $accounts)).";\n");
fwrite(STDOUT, "\n-- ก่อนเปิดใช้งานจริง: ลบบัญชีเดโม\n");
fwrite(STDOUT, "DELETE FROM users WHERE email IN ('{$accounts[0][1]}', '{$accounts[1][1]}');\n");
