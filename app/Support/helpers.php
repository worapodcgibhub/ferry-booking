<?php

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

if (! function_exists('thai_date')) {
    function thai_date(CarbonInterface|string|null $d, bool $short = true): string
    {
        if (! $d) {
            return '-';
        }
        $d = Carbon::parse($d);
        $months = $short
            ? ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.']
            : ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

        return $d->day.' '.$months[$d->month - 1].' '.($d->year + 543);
    }
}

if (! function_exists('thai_datetime')) {
    function thai_datetime(CarbonInterface|string|null $d): string
    {
        return $d ? thai_date($d).' '.Carbon::parse($d)->format('H:i') : '-';
    }
}

if (! function_exists('email_wbr')) {
    /** อีเมลที่ตัดบรรทัดได้หลัง @ (ไม่ตัดกลางชื่อโดเมน เช่น "example.co / m") ผ่าน e() แล้ว ปลอดภัยต่อ XSS */
    function email_wbr(?string $email): \Illuminate\Support\HtmlString
    {
        return new \Illuminate\Support\HtmlString(str_replace('@', '@<wbr>', e((string) $email)));
    }
}

if (! function_exists('thai_months')) {
    /** ชื่อเดือนไทย 12 เดือน (index 0 = มกราคม) */
    function thai_months(bool $short = false): array
    {
        return $short
            ? ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.']
            : ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
    }
}

if (! function_exists('thai_weekdays')) {
    /** วันในสัปดาห์ เริ่มวันอาทิตย์ (index ตรงกับ Carbon dayOfWeek): เต็ม = วันอาทิตย์.. ย่อ = อา. จ. อ. พ. พฤ. ศ. ส. ($dot=false ตัดจุด) */
    function thai_weekdays(bool $short = false, bool $dot = true): array
    {
        if (! $short) {
            return ['วันอาทิตย์', 'วันจันทร์', 'วันอังคาร', 'วันพุธ', 'วันพฤหัสบดี', 'วันศุกร์', 'วันเสาร์'];
        }
        $d = ['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'];

        return $dot ? array_map(fn ($x) => $x.'.', $d) : $d;
    }
}

if (! function_exists('date_numeric')) {
    /** วันที่ตัวเลข วัน/เดือน/ปี ค.ศ. เติมศูนย์ เช่น "05/01/2027" (อ่านง่ายสำหรับชาวต่างชาติ) */
    function date_numeric(CarbonInterface|string|null $d): string
    {
        return $d ? Carbon::parse($d)->format('d/m/Y') : '-';
    }
}
