<?php

namespace App\Console\Commands;

use App\Models\OnlinePayment;
use App\Services\PaymentConfirmer;
use Illuminate\Console\Command;

/**
 * ชดเชย webhook ที่ไม่มา (Omise ไม่รับประกันส่งซ้ำ) และลูกค้าที่ปิดแท็บ: ถาม Omise ซ้ำสำหรับรายการที่ยังรอผล
 *
 * ลำดับ: ยังไม่เคยตรวจก่อน แล้วตรวจล่าสุดนานที่สุดก่อน (หมุนเวียนจริง ไม่ใช่เก่าสุดก่อน) รายการค้างเก่าจึงไม่กินโควตาของรายการใหม่
 * ไม่มีเพดานจำนวนแถวตายตัว (ค่าเริ่มต้นทั้งหมด) แต่มีงบเวลาต่อรอบ ถ้าไม่ทันรอบหน้าจะเริ่มจากแถวที่ตรวจนานสุดต่อ
 * รายการที่อายุเกิน STALE_DAYS วัน: ตรวจครั้งสุดท้ายแล้วปิด (หยุดตรวจ) ตรวจครั้งสุดท้ายเจอว่าจ่ายแล้วก็ยืนยันตามปกติ
 */
class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile {--limit=0 : จำนวนแถวสูงสุดต่อรอบ (0 = ไม่จำกัด)} {--seconds=240 : งบเวลาต่อรอบ (วินาที)}';
    protected $description = 'ตรวจสถานะการชำระเงินออนไลน์ที่ยังรอผลกับ Omise';

    public const STALE_DAYS = 3;

    public function handle(PaymentConfirmer $confirmer): int
    {
        // แถวที่ค้างสถานะ creating โดยไม่มี charge เกิน 10 นาที = สร้างไม่สำเร็จ
        OnlinePayment::where('status', 'creating')->whereNull('charge_id')->where('created_at', '<', now()->subMinutes(10))
            ->update(['status' => 'failed', 'failure_code' => 'create_timeout']);

        $limit = max(0, (int) $this->option('limit'));
        $deadline = microtime(true) + max(1, (int) $this->option('seconds'));
        $staleBefore = now()->subDays(self::STALE_DAYS);

        $ids = OnlinePayment::whereIn('status', OnlinePayment::OPEN)->whereNotNull('charge_id')
            ->orderByRaw('CASE WHEN last_synced_at IS NULL THEN 0 ELSE 1 END')->orderBy('last_synced_at')->orderBy('id')
            ->when($limit > 0, fn ($q) => $q->limit($limit))
            ->pluck('id');

        $n = $failed = $closed = 0;
        foreach ($ids as $id) {
            if (microtime(true) > $deadline) {
                break; // รอบหน้าเริ่มจากแถวที่ตรวจนานสุด จึงไม่มีแถวอดตาย
            }
            try {
                $p = $confirmer->sync($id);
                $n++;
                // อายุเกินกำหนดและยังรอผลหลังตรวจครั้งสุดท้าย: หยุดตรวจ (Omise ปิด charge เองแล้ว)
                if ($p->isOpen() && $p->created_at->lt($staleBefore)) {
                    OnlinePayment::whereKey($p->id)->whereIn('status', OnlinePayment::OPEN)
                        ->update(['status' => 'expired', 'failure_code' => $p->failure_code ?? 'reconcile_stale']);
                    $closed++;
                }
            } catch (\Throwable $e) {
                // แถวเดียวพัง (DB/1020 ฯลฯ) ต้องไม่หยุดทั้งรอบ
                report($e);
                $failed++;
            }
        }
        $this->info("ตรวจแล้ว {$n} รายการ ล้มเหลว {$failed} ปิดเพราะเก่าเกินกำหนด {$closed}");

        return self::SUCCESS;
    }
}
