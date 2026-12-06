<?php

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

// rate limit ต่อ IP ต้องเห็น IP ลูกค้าจริงเมื่ออยู่หลังพร็อกซี แต่ต้องไม่เชื่อ X-Forwarded-For เมื่อไม่ได้ตั้งค่า (กันปลอม IP เลี่ยง limit)

function proxiedIp(): string
{
    $req = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9', 'HTTP_X_FORWARDED_PROTO' => 'https']);
    $ip = (new TrustProxies)->handle($req, fn ($r) => response($r->ip().'|'.($r->isSecure() ? 'https' : 'http')))->getContent();
    // ล้างสถานะ static ของ Symfony Request ไม่ให้รั่วไปเทสต์อื่น
    Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);

    return $ip;
}

it('ไม่ตั้ง TRUSTED_PROXIES (ค่าเริ่มต้น) → ไม่เชื่อ X-Forwarded-For/Proto', function () {
    config(['trustedproxy.proxies' => null]);
    expect(proxiedIp())->toBe('10.0.0.1|http');
});

it('ตั้ง proxy เป็น IP ของพร็อกซีนั้น → เชื่อ header จากพร็อกซีนั้นเท่านั้น', function () {
    config(['trustedproxy.proxies' => ['10.0.0.1']]);
    expect(proxiedIp())->toBe('203.0.113.9|https');

    config(['trustedproxy.proxies' => ['192.0.2.50']]); // ไม่ใช่ผู้เรียกจริง → ไม่เชื่อ
    expect(proxiedIp())->toBe('10.0.0.1|http');
});

it('config/trustedproxy.php อ่านจาก TRUSTED_PROXIES: ว่าง=null, *, รายการคั่น comma', function () {
    $load = function (?string $v) {
        $v === null ? putenv('TRUSTED_PROXIES') : putenv('TRUSTED_PROXIES='.$v);
        $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'] = $v;
        $r = (require config_path('trustedproxy.php'))['proxies'];
        putenv('TRUSTED_PROXIES');
        unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);

        return $r;
    };
    expect($load(null))->toBeNull()->and($load('*'))->toBe('*')->and($load('10.0.0.1, 10.0.0.0/8'))->toBe(['10.0.0.1', '10.0.0.0/8']);
});
