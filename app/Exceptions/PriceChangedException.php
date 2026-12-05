<?php

namespace App\Exceptions;

/** ยอดที่คำนวณในธุรกรรมจองไม่ตรงกับยอดที่ลูกค้ายืนยัน (เช่น แอดมินแก้ราคาพอดี) การจองไม่ถูกสร้าง */
class PriceChangedException extends BookingException
{
    public function __construct(public readonly int $expected, public readonly int $actual)
    {
        parent::__construct('ราคาเปลี่ยนจาก '.number_format($expected).' บาท เป็น '.number_format($actual).' บาท กรุณาตรวจสอบยอดใหม่');
    }
}
