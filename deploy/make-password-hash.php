<?php

/**
 * สร้าง bcrypt hash ของรหัสผ่านเจ้าของระบบ เพื่อนำไปใส่ใน phpMyAdmin เอง (INSERT INTO users ... ดู DEPLOY-CHECKLIST.md)
 *
 * วิธีใช้ (บนเครื่องคุณเอง):   php deploy/make-password-hash.php
 * แล้วพิมพ์รหัสผ่านเมื่อถูกถาม (ระบบไม่เก็บรหัสผ่านลงไฟล์ใดๆ และไม่รับรหัสผ่านทางอาร์กิวเมนต์ เพื่อไม่ให้ค้างในประวัติคำสั่ง)
 * ผลลัพธ์ขึ้นต้นด้วย $2y$12$ ยาว 60 ตัวอักษร ใช้ในช่อง password ของตาราง users ได้ตรงๆ (Laravel ตรวจด้วย bcrypt เดียวกัน)
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

fwrite(STDOUT, "พิมพ์รหัสผ่านเจ้าของระบบ (อย่างน้อย 12 ตัวอักษร) แล้วกด Enter: ");
$password = rtrim((string) fgets(STDIN), "\r\n");

if (mb_strlen($password) < 12) {
    fwrite(STDERR, "สั้นเกินไป: ต้องมีอย่างน้อย 12 ตัวอักษร\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
fwrite(STDOUT, "\nhash (คัดลอกทั้งบรรทัดไปใส่ใน SQL แทน <<BCRYPT_HASH>>):\n{$hash}\n");
