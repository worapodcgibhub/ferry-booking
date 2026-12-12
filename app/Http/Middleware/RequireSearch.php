<?php

namespace App\Http\Middleware;

use App\Services\WizardOptions;
use App\Support\ReserveSearch;
use Closure;
use Illuminate\Http\Request;

/**
 * /reserve ต้องมาจากการค้นหาหน้าแรก (เส้นทาง วัน ผู้โดยสาร) ถ้าค่าไม่ครบหรือใช้ไม่ได้ ส่งกลับหน้าแรก
 * ไม่ถามซ้ำใน wizard
 */
class RequireSearch
{
    public function __construct(private WizardOptions $options) {}

    public function handle(Request $request, Closure $next)
    {
        if (ReserveSearch::fromQuery($request->query(), $this->options)) {
            return $next($request);
        }
        $island = $request->query('island');

        return redirect()->route('home', is_string($island) && $island !== '' ? ['island' => $island] : []);
    }
}
