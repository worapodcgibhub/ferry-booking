<?php

namespace App\Payments;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** เรียก Omise ผ่าน Laravel Http (ไม่ใช้ omise-php) คีย์อยู่ใน Basic auth เท่านั้น ไม่ลง log ข้อความ error ผ่าน redact เสมอ */
class OmiseGateway implements PaymentGateway
{
    private function client(): PendingRequest
    {
        $secret = OmiseConfig::secretKey();
        if ($secret === '') {
            throw new GatewayException('Omise ยังไม่ได้ตั้งค่าคีย์', 'ช่องทางชำระเงินออนไลน์ยังไม่เปิดใช้งาน');
        }

        return Http::baseUrl(rtrim((string) config('services.omise.base_url'), '/'))
            ->withBasicAuth($secret, '')
            ->withHeaders(['Omise-Version' => (string) config('services.omise.api_version')])
            ->acceptJson()->asForm()->timeout(10)->connectTimeout(5);
    }

    public function createCharge(array $request): Charge
    {
        $body = [
            'amount' => $request['amount'],
            'currency' => 'THB',
            'ref_id' => $request['ref_id'],
            'source' => ['type' => $request['method']],
            'metadata' => $request['metadata'],
        ];
        if (! empty($request['return_uri'])) {
            $body['return_uri'] = $request['return_uri'];
        }
        if (! empty($request['expires_at'])) {
            $body['expires_at'] = CarbonImmutable::instance($request['expires_at'])->utc()->format('Y-m-d\TH:i:s\Z');
        }

        return $this->parse($this->send(fn () => $this->client()->post('/charges', $body)));
    }

    public function retrieveCharge(string $chargeId): Charge
    {
        if (! preg_match('/^chrg_(?:test_)?[0-9a-z]+$/', $chargeId)) {
            throw new GatewayException('รหัส charge ไม่ถูกต้อง', 'ไม่พบรายการชำระเงิน');
        }

        return $this->parse($this->send(fn () => $this->client()->get('/charges/'.$chargeId)));
    }

    public function fetchQr(Charge $charge): array
    {
        $uri = (string) $charge->qrDownloadUri;
        $parts = parse_url($uri);
        // อนุญาตเฉพาะ https://api.omise.co/charges/{id ของ charge นี้}/documents/... (กัน SSRF/ภาพของ charge อื่น)
        if (($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'api.omise.co'
            || ! str_starts_with($parts['path'] ?? '', '/charges/'.$charge->id.'/documents/')) {
            throw new GatewayException('QR URL ไม่ตรงกับ charge', 'ไม่พบภาพ QR');
        }
        $response = $this->send(fn () => $this->client()->withHeaders(['Accept' => '*/*'])->get($uri));

        return [$response->body(), 'image/svg+xml'];
    }

    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException $e) {
            throw new GatewayException('เชื่อมต่อ Omise ไม่ได้: '.$e->getMessage());
        }
        if ($response->failed()) {
            $code = (string) ($response->json('code') ?? '');
            $message = (string) ($response->json('message') ?? '');
            $public = match (true) {
                $code === 'not_found' => 'ไม่พบรายการชำระเงิน',
                str_contains($message, 'not enabled') || str_contains($message, 'not supported') => 'ช่องทางชำระเงินนี้ยังไม่เปิดใช้งานในขณะนี้',
                $code === 'invalid_charge' => 'ไม่สามารถสร้างรายการชำระเงินนี้ได้ กรุณาลองช่องทางอื่น',
                default => 'เชื่อมต่อระบบชำระเงินไม่ได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง',
            };

            throw new GatewayException("Omise HTTP {$response->status()} {$code}: {$message}", $public, $code, $response->status());
        }

        return $response;
    }

    private function parse(Response $response): Charge
    {
        $j = $response->json();
        if (! is_array($j) || ($j['object'] ?? null) !== 'charge' || ! is_string($j['id'] ?? null)) {
            throw new GatewayException('Omise ตอบรูปแบบที่ไม่รู้จัก');
        }
        $expires = $j['expires_at'] ?? null;

        return new Charge(
            id: $j['id'],
            status: (string) ($j['status'] ?? ''),
            paid: (bool) ($j['paid'] ?? false),
            amount: (int) ($j['amount'] ?? 0),
            currency: strtoupper((string) ($j['currency'] ?? '')),
            metadata: is_array($j['metadata'] ?? null) ? $j['metadata'] : [],
            authorizeUri: is_string($j['authorize_uri'] ?? null) ? $j['authorize_uri'] : null,
            qrDownloadUri: data_get($j, 'source.scannable_code.image.download_uri'),
            // Omise ส่งเวลาเป็น UTC (ลงท้าย Z) แปลงเป็นเขตเวลาของแอปก่อนเก็บ/แสดง ไม่งั้น datetime ที่เก็บจะเพี้ยน 7 ชั่วโมง
            expiresAt: is_string($expires) ? CarbonImmutable::parse($expires)->setTimezone((string) config('app.timezone')) : null,
            failureCode: is_string($j['failure_code'] ?? null) ? $j['failure_code'] : null,
        );
    }
}
