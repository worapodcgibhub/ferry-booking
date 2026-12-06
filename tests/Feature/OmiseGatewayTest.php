<?php

use App\Payments\GatewayException;
use App\Payments\OmiseGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

// OmiseGateway ตัวจริง ทดสอบกับ Http::fake เท่านั้น (ไม่ออกเน็ต ไม่ใช้คีย์จริง)

beforeEach(function () {
    config(['services.omise.secret_key' => 'skey_test_notarealkey0000', 'services.omise.public_key' => 'pkey_test_notarealkey0000',
        'services.omise.api_version' => '2019-05-29', 'app.timezone' => 'Asia/Bangkok']);
});

function chargeJson(array $over = []): array
{
    return $over + ['object' => 'charge', 'id' => 'chrg_test_abc123', 'status' => 'pending', 'paid' => false, 'amount' => 120000, 'currency' => 'thb',
        'metadata' => ['booking_id' => '5'], 'authorize_uri' => 'https://pay.omise.co/offsites/x', 'expires_at' => '2026-12-06T15:09:13Z',
        'source' => ['scannable_code' => ['image' => ['download_uri' => 'https://api.omise.co/charges/chrg_test_abc123/documents/docu_1/downloads/T']]]];
}

it('สร้าง charge: Basic auth ด้วยคีย์ลับ, Omise-Version, ฟอร์ม source[type]/amount/ref_id/metadata/return_uri/expires_at(UTC)', function () {
    Http::fake(['api.omise.co/charges' => Http::response(chargeJson(), 200)]);

    $c = (new OmiseGateway)->createCharge(['amount' => 120000, 'method' => 'mobile_banking_scb', 'ref_id' => 'ferry-abc', 'return_uri' => 'https://x.test/pay/return/T',
        'expires_at' => new DateTimeImmutable('2026-12-06 22:09:13', new DateTimeZone('Asia/Bangkok')), 'metadata' => ['booking_id' => '5']]);

    Http::assertSent(function (Request $r) {
        parse_str($r->body(), $f);

        return $r->method() === 'POST' && $r->url() === 'https://api.omise.co/charges'
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('skey_test_notarealkey0000:'))
            && $r->hasHeader('Omise-Version', '2019-05-29')
            && $f['amount'] === '120000' && $f['currency'] === 'THB' && $f['source']['type'] === 'mobile_banking_scb'
            && $f['ref_id'] === 'ferry-abc' && $f['return_uri'] === 'https://x.test/pay/return/T' && $f['metadata']['booking_id'] === '5'
            && $f['expires_at'] === '2026-12-06T15:09:13Z';
    });
    expect($c->id)->toBe('chrg_test_abc123')->and($c->currency)->toBe('THB')->and($c->authorizeUri)->toContain('pay.omise.co')->and($c->isSuccessful())->toBeFalse();
});

it('เวลาหมดอายุจาก Omise (UTC) ถูกแปลงเป็นเขตเวลาแอป (ไม่เพี้ยน 7 ชั่วโมง)', function () {
    Http::fake(['api.omise.co/*' => Http::response(chargeJson(), 200)]);

    $c = (new OmiseGateway)->retrieveCharge('chrg_test_abc123');

    expect($c->expiresAt->format('Y-m-d H:i:s'))->toBe('2026-12-06 22:09:13')->and($c->expiresAt->getTimezone()->getName())->toBe('Asia/Bangkok');
});

it('ไม่ส่ง return_uri/expires_at เมื่อไม่มีค่า (PromptPay ไม่มี return_uri)', function () {
    Http::fake(['api.omise.co/charges' => Http::response(chargeJson(), 200)]);

    (new OmiseGateway)->createCharge(['amount' => 5000, 'method' => 'promptpay', 'ref_id' => 'r', 'return_uri' => null, 'expires_at' => null, 'metadata' => []]);

    Http::assertSent(function (Request $r) {
        parse_str($r->body(), $f);

        return ! isset($f['return_uri']) && ! isset($f['expires_at']);
    });
});

it('retrieve: ใช้ GET /charges/{id} และปฏิเสธรหัสที่ไม่ใช่ charge id โดยไม่เรียกเครือข่าย', function () {
    Http::fake(['api.omise.co/*' => Http::response(chargeJson(['status' => 'successful', 'paid' => true]), 200)]);

    expect((new OmiseGateway)->retrieveCharge('chrg_test_abc123')->isSuccessful())->toBeTrue();
    Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === 'https://api.omise.co/charges/chrg_test_abc123');

    Http::fake();
    expect(fn () => (new OmiseGateway)->retrieveCharge('../customers'))->toThrow(GatewayException::class);
    Http::assertNothingSent();
});

it('error จาก Omise: ข้อความภายในไม่มีคีย์, ข้อความลูกค้าเป็นไทยสุภาพ, ไม่รั่วรายละเอียด', function () {
    Http::fake(['api.omise.co/*' => Http::response(['object' => 'error', 'code' => 'authentication_failure', 'message' => 'authentication failed with skey_test_notarealkey0000'], 401)]);

    try {
        (new OmiseGateway)->retrieveCharge('chrg_test_abc123');
        $this->fail('should throw');
    } catch (GatewayException $e) {
        expect($e->getMessage())->not->toContain('notarealkey')->and($e->public)->not->toContain('authentication')->and($e->public)->toContain('ลองใหม่');
    }
});

it('ช่องทางที่ยังไม่เปิดในบัญชี → ข้อความไทยบอกว่ายังไม่เปิดใช้งาน', function () {
    Http::fake(['api.omise.co/*' => Http::response(['object' => 'error', 'code' => 'bad_request', 'message' => 'source type mobile_banking_bbl is not enabled for this account'], 400)]);

    try {
        (new OmiseGateway)->createCharge(['amount' => 5000, 'method' => 'mobile_banking_bbl', 'ref_id' => 'r', 'return_uri' => 'https://x', 'expires_at' => null, 'metadata' => []]);
        $this->fail('should throw');
    } catch (GatewayException $e) {
        expect($e->public)->toContain('ยังไม่เปิดใช้งาน');
    }
});

it('Omise ตอบรูปแบบแปลก/เน็ตล่ม → GatewayException ไม่ใช่ error ดิบ', function () {
    Http::fake(['api.omise.co/*' => Http::response(['object' => 'list'], 200)]);
    expect(fn () => (new OmiseGateway)->retrieveCharge('chrg_test_abc123'))->toThrow(GatewayException::class);

    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 28 timeout'));
    expect(fn () => (new OmiseGateway)->retrieveCharge('chrg_test_abc123'))->toThrow(GatewayException::class);
});

it('ไม่ตั้งคีย์ → ไม่เรียกเครือข่าย', function () {
    config(['services.omise.secret_key' => '']);
    Http::fake();

    expect(fn () => (new OmiseGateway)->retrieveCharge('chrg_test_abc123'))->toThrow(GatewayException::class);
    Http::assertNothingSent();
});

it('QR: ดึงเฉพาะ URL https://api.omise.co/charges/{charge นี้}/documents/ เท่านั้น (กัน SSRF/charge อื่น)', function () {
    Http::fake(['api.omise.co/*' => Http::response('<svg/>', 200)]);
    $gw = new OmiseGateway;
    $mk = fn (string $uri) => new App\Payments\Charge('chrg_test_abc123', 'pending', false, 100, 'THB', [], null, $uri);

    expect($gw->fetchQr($mk('https://api.omise.co/charges/chrg_test_abc123/documents/docu_1/downloads/T'))[0])->toBe('<svg/>');
    foreach (['https://evil.test/charges/chrg_test_abc123/documents/x', 'http://api.omise.co/charges/chrg_test_abc123/documents/x',
        'https://api.omise.co/charges/chrg_test_OTHER/documents/x', 'https://api.omise.co.evil.test/charges/chrg_test_abc123/documents/x',
        'https://api.omise.co/customers/x', 'file:///etc/passwd', ''] as $bad) {
        expect(fn () => $gw->fetchQr($mk($bad)))->toThrow(GatewayException::class);
    }
});
