<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** หน้าที่ยังพัฒนาไม่ครบ: เปิดเฉพาะ APP_ENV=local ที่อื่นตอบ 404 (ตรวจทุก request รวมถึง Livewire update) */
class EnsureLocal
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(app()->isLocal(), 404);

        return $next($request);
    }
}
