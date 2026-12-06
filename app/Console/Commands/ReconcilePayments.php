<?php

namespace App\Console\Commands;

use App\Models\OnlinePayment;
use App\Services\PaymentConfirmer;
use Illuminate\Console\Command;

/** ชดเชย webhook ที่ไม่มา (Omise ไม่รับประกันส่งซ้ำ) และลูกค้าที่ปิดแท็บ: ถาม Omise ซ้ำสำหรับรายการที่ยังรอผล */
class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile {--limit=100}';
    protected $description = 'ตรวจสถานะการชำระเงินออนไลน์ที่ยังรอผลกับ Omise';

    public function handle(PaymentConfirmer $confirmer): int
    {
        // แถวที่ค้างสถานะ creating โดยไม่มี charge เกิน 10 นาที = สร้างไม่สำเร็จ
        OnlinePayment::where('status', 'creating')->whereNull('charge_id')->where('created_at', '<', now()->subMinutes(10))
            ->update(['status' => 'failed', 'failure_code' => 'create_timeout']);

        $n = 0;
        OnlinePayment::whereIn('status', OnlinePayment::OPEN)->whereNotNull('charge_id')
            ->where('created_at', '>', now()->subDays(3))->orderBy('id')->limit((int) $this->option('limit'))->get()
            ->each(function (OnlinePayment $p) use ($confirmer, &$n) {
                $confirmer->sync($p);
                $n++;
            });
        $this->info("ตรวจแล้ว {$n} รายการ");

        return self::SUCCESS;
    }
}
