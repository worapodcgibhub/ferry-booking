<?php

namespace App\Http\Controllers;

use App\Models\OnlinePayment;
use App\Payments\OmiseConfig;
use App\Services\PaymentConfirmer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * webhook ของ Omise (charge.complete): ไม่เชื่อ payload ใช้อ่านแค่รหัส charge เพื่อรู้ว่า "ไปถามแถวไหน" แล้วให้ PaymentConfirmer
 * ดึงสถานะจริงจาก Omise API เอง ตอบ 200 ทันที งานจริงทำหลังตอบ (defer) ถ้า webhook หายไป polling/ปุ่มตรวจสอบ/payments:reconcile ชดเชย
 * ถ้าตั้ง OMISE_WEBHOOK_SECRET จะตรวจลายเซ็น HMAC-SHA256 ตามเอกสาร Omise (ไม่ผ่าน = 400) ถ้าไม่ตั้งก็ยังปลอดภัยเพราะไม่เชื่อ payload
 */
class OmiseWebhookController extends Controller
{
    public const TOLERANCE_SECONDS = 600;

    public function __invoke(Request $request)
    {
        $raw = $request->getContent();
        $secret = OmiseConfig::webhookSecret();
        // production ต้องตั้ง secret: ไม่ตั้ง = ไม่รับ webhook (ตอบ 400 + log) ไม่งั้นใครก็ยิงให้ระบบไปถาม Omise ได้ polling/ปุ่ม/reconcile ยังชดเชยให้
        if ($secret === '' && app()->isProduction()) {
            Log::error('webhook Omise ถูกปฏิเสธ: ยังไม่ได้ตั้ง OMISE_WEBHOOK_SECRET บน production');

            return response('webhook secret not configured', 400);
        }
        if ($secret !== '' && ! $this->validSignature($request, $raw, $secret)) {
            return response('invalid signature', 400);
        }

        $event = json_decode($raw, true);
        $chargeId = is_array($event) && ($event['data']['object'] ?? null) === 'charge' ? ($event['data']['id'] ?? null) : null;
        if (is_string($chargeId) && preg_match('/^chrg_(?:test_)?[0-9a-z]+$/', $chargeId)) {
            $id = OnlinePayment::where('charge_id', $chargeId)->value('id');
            if ($id) {
                defer(function () use ($id) {
                    try {
                        app(PaymentConfirmer::class)->sync($id);
                    } catch (\Throwable $e) {
                        report($e); // ไม่ทำให้ webhook ล้ม ตัวชดเชยจะ sync ซ้ำ
                    }
                });
            }
        }

        // ตอบ 200 เสมอสำหรับ event ที่อ่านได้ (ไม่บอกว่า charge มีในระบบเราหรือไม่)
        return response('ok', 200);
    }

    private function validSignature(Request $request, string $raw, string $secret): bool
    {
        $timestamp = (string) $request->header('Omise-Signature-Timestamp');
        $header = (string) $request->header('Omise-Signature');
        if ($timestamp === '' || $header === '' || ! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }
        // secret เก็บเป็น base64 ต้องถอดก่อนใช้เป็นกุญแจ HMAC
        $key = base64_decode($secret, true);
        if ($key === false || $key === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp.'.'.$raw, $key);
        foreach (explode(',', $header) as $signature) { // ช่วงหมุนเวียน secret ส่งมาสองค่า
            if (hash_equals($expected, strtolower(trim($signature)))) {
                return true;
            }
        }

        return false;
    }
}
