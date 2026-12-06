<?php

namespace Tests\Support;

use App\Payments\Charge;
use App\Payments\GatewayException;
use App\Payments\PaymentGateway;
use Carbon\CarbonImmutable;

/** gateway ปลอมสำหรับเทสต์: ไม่เรียก Omise จริง เก็บ charge ไว้ในหน่วยความจำ แล้วให้เทสต์ปรับสถานะเองด้วย settle()/fail() */
class FakePaymentGateway implements PaymentGateway
{
    /** @var array<string,Charge> */
    public array $charges = [];
    public array $created = [];      // คำขอที่ได้รับ (ไว้ตรวจว่ายอดมาจากฐานข้อมูล)
    public int $retrieves = 0;
    public ?GatewayException $failCreate = null;
    public ?GatewayException $failRetrieve = null;
    private int $n = 0;

    public function createCharge(array $request): Charge
    {
        if ($this->failCreate) {
            throw $this->failCreate;
        }
        $this->created[] = $request;
        $id = 'chrg_test_fake'.str_pad((string) ++$this->n, 6, '0', STR_PAD_LEFT);
        $promptpay = $request['method'] === 'promptpay';
        $charge = new Charge(
            id: $id, status: 'pending', paid: false, amount: $request['amount'], currency: 'THB',
            metadata: $request['metadata'],
            authorizeUri: $promptpay ? null : 'https://pay.omise.co/offsites/'.$id.'/pay',
            qrDownloadUri: $promptpay ? 'https://api.omise.co/charges/'.$id.'/documents/docu_test_1/downloads/ABC' : null,
            expiresAt: ! empty($request['expires_at']) ? CarbonImmutable::instance($request['expires_at']) : null,
        );

        return $this->charges[$id] = $charge;
    }

    public function retrieveCharge(string $chargeId): Charge
    {
        $this->retrieves++;
        if ($this->failRetrieve) {
            throw $this->failRetrieve;
        }

        return $this->charges[$chargeId] ?? throw new GatewayException('not found', 'ไม่พบรายการชำระเงิน', 'not_found', 404);
    }

    public function fetchQr(Charge $charge): array
    {
        return ['<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>', 'image/svg+xml'];
    }

    /** ปรับ charge ที่มีอยู่ (เช่น status, paid, amount, currency, metadata, failureCode) */
    public function set(string $id, array $changes): Charge
    {
        $c = $this->charges[$id];
        $args = [
            'id' => $c->id, 'status' => $c->status, 'paid' => $c->paid, 'amount' => $c->amount, 'currency' => $c->currency,
            'metadata' => $c->metadata, 'authorizeUri' => $c->authorizeUri, 'qrDownloadUri' => $c->qrDownloadUri,
            'expiresAt' => $c->expiresAt, 'failureCode' => $c->failureCode,
        ];

        return $this->charges[$id] = new Charge(...array_merge($args, $changes));
    }

    public function settle(string $id): Charge
    {
        return $this->set($id, ['status' => 'successful', 'paid' => true]);
    }

    public function fail(string $id, string $code = 'payment_cancelled'): Charge
    {
        return $this->set($id, ['status' => 'failed', 'paid' => false, 'failureCode' => $code]);
    }

    public function expire(string $id): Charge
    {
        return $this->set($id, ['status' => 'expired', 'paid' => false]);
    }

    public function lastId(): string
    {
        return array_key_last($this->charges);
    }
}
