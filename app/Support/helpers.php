<?php

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

if (! function_exists('port_name')) {
    /**
     * ชื่อท่าเรือที่ตัดบรรทัดได้เฉพาะหลังคำว่า "ท่าเรือ" (ไม่ตัดกลางชื่อสถานที่ เช่น "เกาะ/กูด" "แหลม/ศอก")
     * ข้อความเดิมครบทุกตัวอักษร ผ่าน e() แล้ว ปลอดภัยต่อ XSS · ชื่อที่ไม่ขึ้นต้นด้วย "ท่าเรือ" ห่อทั้งชื่อด้วย nowrap
     */
    function port_name(?string $name): \Illuminate\Support\HtmlString
    {
        $name = (string) $name;
        $prefix = 'ท่าเรือ';
        if (str_starts_with($name, $prefix) && mb_strlen($name) > mb_strlen($prefix)) {
            $html = e($prefix).'<wbr><span class="whitespace-nowrap">'.e(mb_substr($name, mb_strlen($prefix))).'</span>';
        } else {
            $html = '<span class="whitespace-nowrap">'.e($name).'</span>';
        }

        return new \Illuminate\Support\HtmlString($html);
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

if (! function_exists('datetime_numeric')) {
    /** วันที่+เวลา dd/mm/yyyy HH:mm (ค.ศ. 24 ชม.) ตามเขตเวลาของแอป (Asia/Bangkok) เช่น "05/01/2027 09:30" */
    function datetime_numeric(CarbonInterface|string|null $d): string
    {
        return $d ? Carbon::parse($d)->format('d/m/Y H:i') : '-';
    }
}
