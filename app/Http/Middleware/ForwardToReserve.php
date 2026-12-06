<?php

namespace App\Http\Middleware;

use App\Models\Route;
use App\Services\WizardOptions;
use Closure;
use Illuminate\Http\Request;

/**
 * หน้าจองเดิม /book ส่งต่อไป wizard /reserve พร้อมค่าค้นหา
 * ยกเว้นเส้นทางจริงที่ wizard ยังจองไม่ได้ (เช่น เที่ยวที่ออกจากเกาะ) ซึ่งยังใช้หน้าเดิม
 */
class ForwardToReserve
{
    public function __construct(private WizardOptions $options) {}

    public function handle(Request $request, Closure $next)
    {
        [$origin, $dest] = array_map(
            fn ($v) => is_string($v) && ctype_digit($v) ? (int) $v : 0,
            [$request->query('origin'), $request->query('dest')],
        );
        $exists = Route::where('is_active', true)->where('origin_port_id', $origin)->where('destination_port_id', $dest)->exists();

        if ($exists && ! $this->options->offeredOutbound($origin, $dest)) {
            return $next($request);
        }

        return redirect()->route('reserve', $request->query());
    }
}
