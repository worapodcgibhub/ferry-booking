<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\OnlinePayment;
use App\Payments\GatewayException;
use App\Payments\PaymentGateway;

/**
 * ภาพ QR PromptPay แสดงผ่านแท็ก <img> ที่ชี้มาที่นี่ (proxy) เท่านั้น ไม่ฝัง SVG เป็น HTML
 * จำกัดเฉพาะ charge ของการจองนั้นที่ยังรอจ่ายอยู่ และ gateway ตรวจว่า URL อยู่ใต้ /charges/{id}/documents/ ของ charge นั้นจริง
 */
class PaymentQrController extends Controller
{
    public function __invoke(string $token, int $payment, PaymentGateway $gateway)
    {
        $booking = Booking::where('access_token', $token)->firstOrFail();
        $p = OnlinePayment::where('booking_id', $booking->id)->whereKey($payment)
            ->where('method', 'promptpay')->where('status', 'pending')->whereNotNull('charge_id')->firstOrFail();

        try {
            $charge = $gateway->retrieveCharge($p->charge_id);
            abort_unless($charge->id === $p->charge_id && $charge->status === 'pending' && $charge->qrDownloadUri, 404);
            [$body] = $gateway->fetchQr($charge);
        } catch (GatewayException) {
            abort(404);
        }

        return response($body, 200, [
            'Content-Type' => 'image/svg+xml',
            'X-Content-Type-Options' => 'nosniff',
            // ถ้าใครเปิด URL ภาพตรงๆ ใน tab: ห้ามรัน script/โหลดอะไรทั้งนั้น
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'no-store, private, max-age=0',
            'Content-Disposition' => 'inline; filename="qr.svg"',
        ]);
    }
}
