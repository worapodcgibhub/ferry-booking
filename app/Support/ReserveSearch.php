<?php

namespace App\Support;

use App\Models\Route;
use App\Services\PriceCalculator;
use App\Services\WizardOptions;
use Illuminate\Support\Carbon;

/**
 * ค่าค้นหาที่หน้าแรกส่งมายัง /reserve (query string) ตรวจแล้วอย่างเข้มงวด คืน null ถ้าไม่ครบหรือใช้ไม่ได้
 * origin, dest (id ท่า), type (oneway|round), date, ret (Y-m-d, ไป-กลับเท่านั้น), adults, children, ages (อายุเด็กคั่นด้วย ,)
 * buy (ไม่บังคับ): index เด็กเล็กที่ลูกค้าติ๊กซื้อที่นั่ง คั่นด้วย ,
 * `pax=N` แบบเก่าอ่านเป็นผู้ใหญ่ N คน (ลิงก์เก่าและ /book)
 * ใช้ร่วมกันโดย middleware ของ /reserve และหน้าแรก (ตอนกลับมาแก้ค่า)
 */
final class ReserveSearch
{
    /**
     * @param  list<int>  $childAges
     * @param  list<int>  $childBuy  index เด็กเล็กที่ลูกค้าติ๊กซื้อที่นั่งเอง (กรองแล้ว ดู buyFromQuery)
     */
    public function __construct(
        public readonly Route $route,
        public readonly string $direction,
        public readonly string $tripType,
        public readonly string $date,
        public readonly ?string $ret,
        public readonly int $adults,
        public readonly array $childAges,
        public readonly array $childBuy = [],
    ) {}

    /**
     * buy (index เด็กเริ่ม 0 คั่นด้วย , เฉพาะที่ลูกค้าติ๊กเอง): ไม่บังคับ ค่าที่ผิดรูปแบบหรือชี้เด็กที่ไม่ใช่เด็กเล็กถูกตัดทิ้ง
     * (ไม่ทำให้ค้นหาไม่ผ่าน) ส่วนที่ระบบติ๊กให้ไม่รับจาก URL: PriceCalculator::plan คำนวณใหม่ทุกครั้ง แก้ URL จึงไม่ได้ส่วนลดเกินสิทธิ์
     *
     * @param  list<int>  $childAges
     * @return list<int>
     */
    public static function buyFromQuery(array $query, array $childAges): array
    {
        $raw = is_string($query['buy'] ?? null) ? trim($query['buy']) : '';
        $idx = [];
        foreach ($raw === '' ? [] : explode(',', $raw) as $part) {
            $part = trim($part);
            if (ctype_digit($part) && strlen($part) <= 2) {
                $idx[] = (int) $part;
            }
        }

        return app(PriceCalculator::class)->validBuy($childAges, $idx);
    }

    /** วันสุดท้ายที่จองได้ (วันนี้ + booking_max_advance_days) จุดเดียวที่ใช้ทั้ง /reserve หน้าแรก และ wizard */
    public static function lastBookableDate(): Carbon
    {
        return today()->addDays((int) config('ferry.booking_max_advance_days'));
    }

    public static function fromQuery(array $query, WizardOptions $options): ?self
    {
        $text = fn (string $key) => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        $int = fn (string $key) => ctype_digit($text($key)) ? (int) $text($key) : null;

        $origin = $int('origin') ?? 0;
        $dest = $int('dest') ?? 0;
        if ($route = $options->offeredOutbound($origin, $dest)) {
            $direction = 'to_island';
        } elseif ($route = $options->offeredFromIsland($origin, $dest)) {
            $direction = 'from_island';
        } else {
            return null;
        }

        $max = self::lastBookableDate();
        $date = self::parseDate($text('date'));
        if (! $date || $date->lt(today()) || $date->gt($max)) {
            return null;
        }
        $type = $text('type');
        $ret = null;
        if ($type === 'round') {
            $back = self::parseDate($text('ret'));
            if (! $back || $back->lt($date) || $back->gt($max)) {
                return null;
            }
            $ret = $back->toDateString();
        } elseif ($type !== 'oneway') {
            return null;
        }

        $adults = $int('adults') ?? $int('pax');
        $children = $int('children') ?? 0;
        if ($adults === null || $adults < 1 || $adults + $children > max(1, (int) config('ferry.max_passengers'))) {
            return null;
        }
        $ages = [];
        if ($children > 0) {
            $parts = explode(',', $text('ages'));
            if (count($parts) !== $children) {
                return null;
            }
            foreach ($parts as $part) {
                $part = trim($part);
                if (! ctype_digit($part) || strlen($part) > 2 || (int) $part > (int) config('ferry.child_max_age')) {
                    return null;
                }
                $ages[] = (int) $part;
            }
        }

        return new self($route, $direction, $type, $date->toDateString(), $ret, $adults, $ages, self::buyFromQuery($query, $ages));
    }

    private static function parseDate(string $value): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = Carbon::createFromFormat('!Y-m-d', $value);

        return $date && $date->toDateString() === $value ? $date : null;
    }
}
