<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * header ความปลอดภัยพื้นฐานของทุกคำตอบจาก Laravel (รวมหน้า error)
 * ตั้งใจไม่ใส่ Content-Security-Policy (Livewire/Alpine ต้องการ inline script ต้องตั้งแบบมี nonce แยกต่างหาก) และไม่ใส่ HSTS
 * (ต้องเปิดที่โฮสต์หลังยืนยันว่า HTTPS ใช้ได้ทั้งโดเมน) ไฟล์ static ที่เว็บเซิร์ฟเวอร์ส่งเองไม่ผ่านที่นี่
 */
class SecurityHeaders
{
    public const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'accelerometer=(), autoplay=(), camera=(), display-capture=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), midi=(), payment=(), usb=(), xr-spatial-tracking=()',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
