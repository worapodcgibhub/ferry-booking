<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * หน้าจองเดิม /book ส่งต่อไป wizard /reserve ทุกกรณี พร้อมค่าค้นหา (ลิงก์เก่ายังใช้ได้)
 * โค้ดหน้าเดิม (BookingFlow) ยังเก็บไว้แต่เข้าผ่าน URL ไม่ได้แล้ว
 */
class ForwardToReserve
{
    public function handle(Request $request, Closure $next)
    {
        $query = $request->query();
        // หน้าเดิมถือว่าเที่ยวเดียว เว้นแต่ type=round และมีวันกลับ (wizard ตั้งต้นเป็นไป-กลับ จึงต้องระบุ)
        if (array_intersect_key($query, array_flip(['origin', 'dest', 'type', 'date', 'ret', 'pax']))) {
            $query['type'] = ($query['type'] ?? null) === 'round' && ! empty($query['ret']) ? 'round' : 'oneway';
        }

        return redirect()->route('reserve', $query);
    }
}
