<?php

use App\Livewire\BookingPay;
use App\Models\Booking;
use App\Models\OnlinePayment;
use App\Models\Trip;
use App\Payments\Methods;
use App\Payments\PaymentGateway;
use App\Services\BookingService;
use App\Services\OnlinePaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Support\FakePaymentGateway;

// หน้าชำระเงิน (ขั้น 4/4) จัดหน้าใหม่: 3 การ์ดเรียงลงมา ไม่ใช้แท็บ ตรรกะการจ่ายเดิมทั้งหมด ใช้ FakePaymentGateway ไม่เรียก Omise จริง

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    config(['services.omise.secret_key' => 'skey_test_notarealkey0000', 'services.omise.public_key' => 'pkey_test_notarealkey0000', 'services.omise.webhook_secret' => '']);
    config(['ferry.bank' => ['name' => 'ธนาคารทดสอบ', 'account_name' => 'บริษัท เรือทดสอบ จำกัด', 'account_no' => '123-4-56789-0']]);
    $this->gw = new FakePaymentGateway;
    $this->app->instance(PaymentGateway::class, $this->gw);
    Mail::fake();
});

function layoutBooking(): Booking
{
    $trip = Trip::where('departs_at', '>', now()->addDay())->orderBy('departs_at')->firstOrFail();

    return app(BookingService::class)->create([
        'outbound_trip_id' => $trip->id, 'passengers' => 2, 'contact_name' => 'ทดสอบ', 'contact_phone' => '0812345678',
        'contact_email' => 'layout@example.test', 'idempotency_key' => bin2hex(random_bytes(8)),
    ]);
}

it('เปิดหน้าชำระเงินไม่สร้าง charge: ไม่เรียก Omise ไม่มีแถว online_payments ไม่มีภาพ QR จนกว่าจะกด "แสดง QR"', function () {
    $b = layoutBooking();

    $this->get(route('booking.pay', $b->access_token))->assertOk()
        ->assertSee('data-method="promptpay"', false)->assertSee('แสดง QR')
        ->assertDontSee('data-promptpay ', false)->assertDontSee('/qr"', false);
    Livewire::test(BookingPay::class, ['token' => $b->access_token])->call('refresh');

    expect($this->gw->created)->toBeEmpty()
        ->and(OnlinePayment::where('booking_id', $b->id)->count())->toBe(0);
});

it('3 การ์ดเรียงลงมา (ไม่มีแท็บ) ตารางแอปธนาคาร 3 คอลัมน์ 5 ช่องตามลำดับเดิม ชื่อธนาคารเป็นตัวอักษรเสมอ', function () {
    $b = layoutBooking();
    $html = $this->get(route('booking.pay', $b->access_token))->assertOk()
        ->assertSee('ชำระผ่านแอปธนาคาร')->assertSee('PromptPay สแกน QR')->assertSee('โอนเงินแล้วแนบสลิป')
        ->assertDontSee('role="tablist"', false)->assertDontSee('role="tab"', false)
        ->assertSee('data-bank-grid', false)->assertSee('grid-cols-3', false)
        ->assertSeeInOrder(['ไทยพาณิชย์', 'กสิกรไทย', 'กรุงศรี', 'กรุงเทพ', 'กรุงไทย'])
        ->getContent();

    $banks = array_keys(array_filter(Methods::ALL, fn ($m) => $m['kind'] === 'redirect'));
    $positions = array_map(fn ($k) => strpos($html, 'data-method="'.$k.'"'), $banks);
    expect($positions)->each->toBeInt()->and($positions)->toBe(collect($positions)->sort()->values()->all());
    expect(strpos($html, 'data-group="bank"'))->toBeLessThan(strpos($html, 'data-group="promptpay"'))
        ->and(strpos($html, 'data-group="promptpay"'))->toBeLessThan(strpos($html, 'data-group="transfer"'));
    preg_match_all('/aria-hidden="true">(\d+)<\/span>(?:\s|<!--.*?-->|<img[^>]*>)*<span>(ชำระผ่านแอปธนาคาร|PromptPay สแกน QR|โอนเงินแล้วแนบสลิป)</u', $html, $m);
    expect($m[1])->toBe(['1', '2', '3']); // เลขการ์ดต่อเนื่อง (ไม่กระโดด)
    foreach ($banks as $k) {
        expect($html)->toContain('aria-label="'.Methods::label($k).'"'); // ชื่อเต็มสำหรับโปรแกรมอ่านหน้าจอ
    }
    if (! is_file(public_path('images/pay/scb.svg')) && ! is_file(public_path('images/pay/scb.png'))) {
        expect($html)->not->toContain('data-bank-logo');
    }
});

it('มีไฟล์โลโก้ใน public/images/pay → ธนาคารแสดงลายเส้นบนสี่เหลี่ยมสีแบรนด์ (กรุงศรี = krungsri.svg) + ไอคอน PromptPay 48px ข้างหัวการ์ด (ไม่ลบไฟล์จริงที่มีอยู่)', function () {
    $dir = public_path('images/pay');
    $madeDir = ! is_dir($dir);
    $made = [];
    try {
        if ($madeDir) {
            mkdir($dir, 0755, true);
        }
        foreach (['ktb.svg', 'krungsri.svg', 'promptpay.png'] as $name) {
            if (! is_file("{$dir}/{$name}")) {
                file_put_contents("{$dir}/{$name}", str_ends_with($name, '.svg') ? '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"></svg>' : 'png');
                $made[] = "{$dir}/{$name}";
            }
        }
        $b = layoutBooking();
        $html = $this->get(route('booking.pay', $b->access_token))->assertOk()
            ->assertSee('src="'.asset('images/pay/ktb.svg').'"', false)->assertSee('src="'.asset('images/pay/krungsri.svg').'"', false)
            ->assertSee('data-bank-logo', false)->assertSee('background-color: #1ba5e1', false)->assertSee('background-color: #fec43b', false)
            ->assertSee('กรุงไทย')->assertSee('กรุงศรี') // ชื่อยังแสดงคู่กับโลโก้
            ->assertSee('src="'.asset('images/pay/promptpay.png').'"', false)->assertSee('data-card-icon', false)->getContent();
        expect($html)->toMatch('/<img src="[^"]*promptpay\.png" alt="PromptPay" width="48" height="48"[^>]*data-card-icon>(?:\s|<!--.*?-->)*<span>PromptPay สแกน QR<\/span>/u');
    } finally {
        foreach ($made as $path) {
            is_file($path) && unlink($path);
        }
        if ($madeDir && is_dir($dir) && count(scandir($dir)) === 2) {
            rmdir($dir);
        }
    }
});

it('กด "แสดง QR" → charge เดียว ยอด = total_amount × 100, QR อยู่ในการ์ด PromptPay และยังเปลี่ยนไปแอปธนาคาร/โอนได้', function () {
    $b = layoutBooking();

    Livewire::test(BookingPay::class, ['token' => $b->access_token])->call('choose', 'promptpay')
        ->assertSee('data-promptpay', false)->assertSee('บันทึกภาพ QR')->assertDontSee('แสดง QR')
        ->assertSee('data-method="mobile_banking_scb"', false)->assertSee('data-method="transfer"', false);

    expect($this->gw->created)->toHaveCount(1)
        ->and($this->gw->created[0]['amount'])->toBe($b->fresh()->total_amount * 100)
        ->and(OnlinePayment::where('booking_id', $b->id)->where('status', 'pending')->count())->toBe(1);

    $html = $this->get(route('booking.pay', $b->access_token))->assertOk()->getContent(); // เปิดซ้ำ: ใช้ใบเดิม ไม่สร้างใหม่
    expect($this->gw->created)->toHaveCount(1);
    $card = strpos($html, 'data-group="promptpay"');
    expect(strpos($html, 'data-promptpay '))->toBeGreaterThan($card)
        ->and(strpos($html, 'data-promptpay '))->toBeLessThan(strpos($html, 'data-group="transfer"'));
});

it('แอปธนาคารที่รออนุมัติ: แสดงในการ์ดแอปธนาคาร ช่องธนาคารนั้นเป็น "เลือกอยู่" การ์ดอื่นยังกดเปลี่ยนวิธีได้', function () {
    $b = layoutBooking();
    app(OnlinePaymentService::class)->start($b, 'mobile_banking_kbank');

    $html = $this->get(route('booking.pay', $b->access_token))->assertOk()
        ->assertSee('data-mobile-banking', false)->assertSee('ไปอนุมัติที่แอปธนาคาร')->assertSee('เลือกอยู่')
        ->assertSee('data-method="promptpay"', false)->assertSee('data-method="transfer"', false)->getContent();
    expect(strpos($html, 'data-mobile-banking'))->toBeGreaterThan(strpos($html, 'data-group="bank"'))
        ->and(strpos($html, 'data-mobile-banking'))->toBeLessThan(strpos($html, 'data-group="promptpay"'))
        ->and($html)->toMatch('/data-method="mobile_banking_kbank"[^>]*aria-current="true"/');
});

it('การ์ดโอนเงิน: มีบัญชี → เลขบัญชี + คัดลอก + ปุ่มแนบสลิปไปหน้าสถานะ #pay, ไม่มีบัญชี → ข้อความติดต่อร้าน', function () {
    $b = layoutBooking();
    $slip = e(route('booking.show', $b->access_token).'#pay');

    $this->get(route('booking.pay', $b->access_token))->assertOk()
        ->assertSee('data-transfer-account', false)->assertSee('123-4-56789-0')->assertSee('บริษัท เรือทดสอบ จำกัด')
        ->assertSee('คัดลอกเลขบัญชี')->assertSee('href="'.$slip.'"', false)->assertSee('แนบสลิป');

    config(['ferry.bank.account_no' => '']);
    $this->get(route('booking.pay', $b->access_token))->assertOk()
        ->assertDontSee('data-transfer-account', false)->assertSee('data-transfer-contact', false)
        ->assertSee('ติดต่อร้านเพื่อรับเลขบัญชีก่อนโอนเงิน')->assertSee('href="'.$slip.'"', false);
});

it('จ่ายไม่ได้แล้ว (หมดเวลา) → ไม่มีการ์ดและปุ่มวิธีชำระเลย รวมถึงการ์ดโอนเงิน', function () {
    $b = layoutBooking();
    $b->forceFill(['booking_status' => 'expired'])->save();

    $this->get(route('booking.pay', $b->access_token))->assertOk()->assertSee('หมดเวลาการจอง')
        ->assertDontSee('data-method=', false)->assertDontSee('data-group=', false)->assertDontSee('data-pay-methods', false);
});
