<?php

namespace App\Payments;

interface PaymentGateway
{
    /**
     * สร้าง charge ฝั่งเซิร์ฟเวอร์ ยอดเป็นสตางค์ THB
     *
     * @param  array{amount:int,method:string,ref_id:string,return_uri:?string,expires_at:?\DateTimeInterface,metadata:array<string,scalar>}  $request
     *
     * @throws GatewayException
     */
    public function createCharge(array $request): Charge;

    /** @throws GatewayException */
    public function retrieveCharge(string $chargeId): Charge;

    /** ดึงไฟล์ภาพ QR ของ charge นั้น (เฉพาะ URL ของ Omise ที่เป็นของ charge นี้) คืน [bytes, mime] */
    public function fetchQr(Charge $charge): array;
}
