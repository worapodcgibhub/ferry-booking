<?php

/**
 * พร็อกซี/โหลดบาลานเซอร์ที่เชื่อ header X-Forwarded-* (ใช้โดย Illuminate\Http\Middleware\TrustProxies)
 * ค่าว่าง (ค่าเริ่มต้น) = ไม่เชื่อ header เหล่านี้เลย: IP = ที่อยู่ที่ต่อเข้ามาตรงๆ (ปลอดภัยเมื่อไม่มีพร็อกซี เพราะคนนอกปลอม X-Forwarded-For เลี่ยง rate limit ไม่ได้)
 * ตั้ง TRUSTED_PROXIES ใน .env เมื่ออยู่หลังพร็อกซีของโฮสต์: รายการ IP/CIDR คั่นด้วย comma หรือ * (เชื่อทุกแหล่ง ใช้เมื่อเซิร์ฟเวอร์รับคำขอจากพร็อกซีเท่านั้น)
 */
$raw = trim((string) env('TRUSTED_PROXIES', ''));

return [
    'proxies' => $raw === '' ? null : ($raw === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $raw))))),
];
