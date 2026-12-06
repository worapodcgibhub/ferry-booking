<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * การชำระเงินออนไลน์ (Omise) แยกจากตาราง payments ของการโอน+สลิปโดยตั้งใจ: payments ต้องมี slip_path เสมอ
 * และหลังบ้าน/หน้าสถานะอ่านสถานะของมันแบบตายตัว การเพิ่มตารางใหม่จึงไม่แตะข้อมูลหรือตรรกะเดิมเลย (ไม่มี ALTER)
 * ทำซ้ำได้: ข้ามถ้ามีตารางแล้ว
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('online_payments')) {
            return;
        }

        Schema::create('online_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->string('provider', 20)->default('omise');
            $table->string('method', 30);                       // promptpay | mobile_banking_*
            $table->string('charge_id', 64)->nullable()->unique(); // unique: ผูก 1 charge กับ 1 แถวเท่านั้น (กันยืนยันซ้ำ)
            $table->string('ref_id', 64)->unique();             // ส่งให้ Omise เป็น ref_id (ใช้ซ้ำไม่ได้ต่อบัญชี) แยกคนละค่าต่อความพยายาม
            $table->string('return_token', 64)->unique();       // สุ่ม ใช้ใน return_uri แทนโทเคนการจอง (ไม่ส่งโทเคนจริงไปให้บุคคลที่สาม)
            $table->unsignedInteger('amount_satang');           // คำนวณจาก bookings.total_amount ในฐานข้อมูลเท่านั้น
            $table->string('currency', 3)->default('THB');
            // creating | pending | abandoned | verified | failed | expired | refund_required | refunded
            $table->string('status', 20)->default('creating');
            $table->string('gateway_status', 20)->nullable();   // status ดิบล่าสุดจาก Omise
            $table->string('failure_code', 60)->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('last_synced_at')->nullable();
            // ต้องคืนเงิน: cancelled | no_seats | duplicate | mismatch | not_open
            $table->string('refund_reason', 20)->nullable();
            $table->dateTime('refund_required_at')->nullable();
            $table->dateTime('refunded_at')->nullable();
            $table->text('refund_note')->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['booking_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');
    }
};
