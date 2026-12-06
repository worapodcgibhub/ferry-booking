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
    public function __invoke(string $returnToken, PaymentConfirmer $confirmer)
    {
        $payment = OnlinePayment::where('return_token', $returnToken)->with('booking')->firstOrFail();
        $confirmer->sync($payment);

        return redirect()->route('booking.pay', ['token' => $payment->booking->access_token]);
    }
}
