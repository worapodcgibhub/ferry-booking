<?php

namespace App\Support;

use App\Models\Route;
use App\Services\WizardOptions;
use Illuminate\Support\Carbon;

/**
 * ค่าค้นหาที่หน้าแรกส่งมายัง /reserve (query string) ตรวจแล้วอย่างเข้มงวด คืน null ถ้าไม่ครบหรือใช้ไม่ได้
 * origin, dest (id ท่า), type (oneway|round), date, ret (Y-m-d, ไป-กลับเท่านั้น), adults, children, ages (อายุเด็กคั่นด้วย ,)
 * `pax=N` แบบเก่าอ่านเป็นผู้ใหญ่ N คน (ลิงก์เก่าและ /book)
 * ใช้ร่วมกันโดย middleware ของ /reserve และหน้าแรก (ตอนกลับมาแก้ค่า)
 */
final class ReserveSearch
{
    /** @param list<int> $childAges */
    public function __construct(
        public readonly Route $route,
        public readonly string $direction,
        public readonly string $tripType,
        public readonly string $date,
        public readonly ?string $ret,
        public readonly int $adults,
        public readonly array $childAges,
    ) {}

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

        $max = today()->addDays((int) config('ferry.booking_max_advance_days'));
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

        return new self($route, $direction, $type, $date->toDateString(), $ret, $adults, $ages);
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
