<?php

namespace App\Http\Controllers;

use App\Models\OnlinePayment;
use App\Services\PaymentConfirmer;

/**
 * return_uri ของ mobile banking: ไม่เชื่อสิ่งที่มากับ URL เลย (ไม่อ่าน query) ใช้แค่โทเคนสุ่มหาแถวของเรา
 * แล้วถาม Omise เองผ่าน PaymentConfirmer แล้วพาไปหน้าจ่ายเงินของการจองนั้น (ไม่มีข้อมูลส่วนตัวใน URL)
 */
class PaymentReturnController extends Controller
{
    /** อายุของ return_token (ชั่วโมง นับจากสร้างรายการชำระเงิน) */
    public const TOKEN_HOURS = 24;

    public function __invoke(string $returnToken, PaymentConfirmer $confirmer)
    {
        $payment = OnlinePayment::where('return_token', $returnToken)->with('booking')->firstOrFail();
        // โทเคนนี้ถูกส่งให้ธนาคาร/Omise (อยู่ในประวัติแอปธนาคาร) จึงใช้ได้ช่วงสั้นๆ หลังสร้างเท่านั้น เลยแล้วไม่พาไปหน้าจองเต็ม
        if ($payment->created_at->lt(now()->subHours(self::TOKEN_HOURS))) {
            return response()->view('payment-return-expired')->header('Cache-Control', 'no-store, private');
        }
        $confirmer->sync($payment);

        return redirect()->route('booking.pay', ['token' => $payment->booking->access_token]);
    }
}
