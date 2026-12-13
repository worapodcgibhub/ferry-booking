@php
    $status = $booking->booking_status;
    $payable = $booking->isOpenForPayment();
    $failure = fn ($p) => match (true) {
        $p->status === 'expired' => 'รายการชำระเงินหมดอายุแล้ว',
        $p->failure_code === 'insufficient_balance' => 'ยอดเงินไม่พอหรือเกินวงเงินของช่องทางนี้',
        $p->failure_code === 'payment_cancelled' => 'การชำระเงินถูกยกเลิก',
        $p->failure_code === 'timeout' => 'หมดเวลารออนุมัติการชำระเงิน',
        default => 'ชำระเงินไม่สำเร็จ',
    };
    $left = $booking->expires_at ? max(0, (int) now()->diffInSeconds($booking->expires_at, false)) : 0;
    $qrLeft = $active?->expires_at ? max(0, (int) now()->diffInSeconds($active->expires_at, false)) : $left;
    // จัดหน้าอย่างเดียว (R2): หน้าเลือกวิธีชำระ (เงื่อนไขเดียวกับ @else ของรายการสถานะด้านล่าง) เป็นสองคอลัมน์ตั้งแต่ split
    //   ซ้าย = วิธีชำระ (3 การ์ด) · ขวา = ยอด/สรุปขา + ตัวนับเวลาถือที่นั่ง (sticky ตั้งแต่ lg)
    //   มือถือ: flex-col + order-1..8 ให้ลำดับเหมือนเดิม (หัว 1 · error 2 · info 3 · ตัวนับเวลา 4 · ชำระไม่สำเร็จ 5 · วิธีชำระ 6 · ติดต่อ 7 · หมายเหตุ 8)
    //   สถานะอื่น (สำเร็จ/คืนเงิน/หมดเวลา/แจ้งโอนแล้ว): คอลัมน์เดียวกว้างไม่เกิน max-w-2xl
    $payLayout = $status === 'pending' && ! $refund && $booking->payment_status !== 'submitted';
@endphp
<div class="flex min-h-dvh flex-col split:min-h-0 split:rounded-card split:border split:border-slate-200 split:bg-white split:shadow-sm" @if ($active) wire:poll.4s="refresh" @endif>
    {{-- split ขึ้นไป: โลโก้อยู่ใน header เว็บไซต์แล้ว แถบนี้เหลือป้ายขั้น 4/4 กับลิงก์สถานะการจอง --}}
    {{-- มือถือ (< split, R2c): ทุกชิ้นบรรทัดเดียว (whitespace-nowrap) ลดขนาดชื่อเว็บ/โลโก้/ช่องไฟให้พอดีถึง 360 (ตัวอักษร 125% ก็พอดี) · split ขึ้นไปเหมือนเดิม --}}
    <header class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 max-split:gap-2 split:justify-end split:px-6">
        <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-2 split:hidden rounded-small focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
            <x-ship-logo class="size-8 max-split:size-7" />
            <span class="whitespace-nowrap text-title max-split:text-lg">เรือไปเกาะ</span>
        </a>
        <span class="flex shrink-0 items-center gap-3 max-split:gap-2">
            <span data-step="4" data-tone="purple" class="inline-flex shrink-0 items-center rounded-full bg-purple px-3 py-1 text-sm font-bold text-white tabular-nums max-split:px-2.5"><span class="sr-only">ขั้นตอนที่ </span>4/4</span>
            <a href="{{ route('booking.show', $booking->access_token) }}" class="whitespace-nowrap rounded-small text-sm font-semibold text-primary underline focus-visible:outline-2 focus-visible:outline-primary max-split:text-[0.8125rem]">สถานะการจอง</a>
        </span>
    </header>

    @if ($testMode)
        <div data-test-mode-badge class="bg-amber-100 px-4 py-2 text-center text-sm font-semibold text-amber-800" role="note">โหมดทดสอบ ไม่มีการตัดเงินจริง</div>
    @endif

    <div @class([
        'flex-1 px-4 py-5',
        'flex flex-col gap-4 split:grid split:grid-cols-[minmax(0,1fr)_280px] split:items-start split:gap-x-6 split:gap-y-4 split:px-6 split:pb-6 lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-x-8' => $payLayout,
        'space-y-4 split:mx-auto split:w-full split:max-w-2xl split:px-6' => ! $payLayout,
    ])>
        @if ($status === 'confirmed')
            <h1 class="text-2xl font-bold text-green">ชำระเงินสำเร็จ ยืนยันการจองแล้ว</h1>
            <p class="rounded-card bg-green-50 p-4" role="status">เรารับชำระเงินของเลขจอง <span class="font-bold">{{ $booking->reference }}</span> แล้ว และส่งอีเมลยืนยันไปที่ <span class="font-semibold break-words" data-email>{{ email_wbr($booking->contact_email) }}</span> มาถึงท่าก่อนเรือออกอย่างน้อย 30 นาที</p>
            <x-ui.button :href="route('booking.show', $booking->access_token)" block>ดูรายละเอียดการจอง</x-ui.button>
        @elseif ($refund)
            <h1 class="text-2xl font-bold text-danger">ได้รับเงินแล้ว แต่ยืนยันการจองไม่ได้</h1>
            <div class="rounded-card border border-danger bg-danger-50 p-4" role="alert" data-refund-notice>
                <p class="font-semibold">{{ \App\Models\OnlinePayment::REFUND_REASONS[$refund->refund_reason] ?? 'ต้องตรวจสอบการชำระเงิน' }}</p>
                @if ($refund->status === 'refunded')
                    <p class="mt-1">ทีมงานคืนเงิน {{ number_format($refund->amount_baht) }} บาท ให้คุณแล้วเมื่อ {{ datetime_numeric($refund->refunded_at) }} น.</p>
                @else
                    <p class="mt-1">ทีมงานจะคืนเงิน {{ number_format($refund->amount_baht) }} บาท ให้คุณเต็มจำนวน ไม่ต้องจ่ายซ้ำ เรากำลังส่งอีเมลแจ้งไปที่ <span class="break-words" data-email>{{ email_wbr($booking->contact_email) }}</span></p>
                @endif
            </div>
            <x-ui.button :href="route('reserve')" block>จองใหม่</x-ui.button>
        @elseif ($status !== 'pending')
            <h1 class="text-2xl font-bold">{{ $status === 'expired' ? 'หมดเวลาการจอง' : 'การจองถูกยกเลิก' }}</h1>
            <p class="rounded-card bg-slate-100 p-4">{{ $status === 'expired' ? 'การจองนี้หมดเวลาและระบบคืนที่นั่งแล้ว' : 'การจองนี้ถูกยกเลิกแล้ว' }} หากคุณเพิ่งชำระเงินไปแล้ว ระบบจะตรวจสอบและแจ้งผลทางอีเมล</p>
            <x-ui.button :href="route('reserve')" block>จองใหม่</x-ui.button>
        @elseif ($booking->payment_status === 'submitted')
            <h1 class="text-2xl font-bold">แจ้งโอนแล้ว รอตรวจยอด</h1>
            <p class="rounded-card bg-primary-50 p-4">คุณส่งสลิปการโอนไว้แล้ว ทีมงานกำลังตรวจยอด</p>
            <x-ui.button :href="route('booking.show', $booking->access_token)" block>ดูสถานะการจอง</x-ui.button>
        @else
            {{-- คอลัมน์ขวา: ยอด/สรุปขา + ตัวนับเวลาถือที่นั่ง (มือถือ contents: order ไปตำแหน่งเดิม) --}}
            <div class="contents split:col-start-2 split:row-start-1 split:flex split:flex-col split:gap-4 lg:sticky lg:top-20" data-pay-aside>
            <div data-pay-head class="order-1 split:order-none split:rounded-card split:border split:border-slate-200 split:p-4">
                <h1 class="text-2xl font-bold">ชำระเงิน</h1>
                <p class="mt-1 text-slate-600">เลขจอง <span class="font-semibold text-navy">{{ $booking->reference }}</span> · {{ $booking->passengers }} คน</p>
                <p class="mt-2 text-3xl font-bold text-primary tabular-nums" data-amount>{{ number_format($booking->total_amount) }} บาท</p>
                <div class="mt-3 rounded-control bg-sea-50 p-3 text-sm" data-pay-summary>
                    <p class="font-semibold text-slate-600">ค่าโดยสารเรือ</p>
                    <ul class="mt-1 space-y-1">
                        @foreach ($booking->legs->sortBy(fn ($l) => $l->trip->departs_at) as $leg)
                            <li><span class="font-semibold">{{ $leg->direction === 'return' ? 'ขากลับ' : 'ขาไป' }}</span> {{ $leg->trip->route->label }} <span class="whitespace-nowrap">{{ datetime_numeric($leg->trip->departs_at) }} น.</span></li>
                        @endforeach
                    </ul>
                </div>
            </div>


            @php
                // จัดหน้าอย่างเดียว: 3 การ์ดเรียงลงมา (แอปธนาคาร / PromptPay / โอน+สลิป) ทุกปุ่มยังเรียก choose() / goToBank() / check() เดิม
                $qrActive = $active && $active->method === 'promptpay';
                $bankActive = $active && ! $qrActive;
                $bankMethods = collect($methods)->filter(fn ($m) => $m['kind'] === 'redirect');
                $hasQr = isset($methods['promptpay']);
                // ไอคอน PromptPay ข้างหัวการ์ด: public/images/pay/promptpay.png (หรือ .svg) ไม่มีไฟล์ = หัวการ์ดเป็นตัวอักษรอย่างเดียว
                $promptpayLogo = collect(['png', 'svg'])->map(fn ($ext) => "images/pay/promptpay.{$ext}")->first(fn ($path) => is_file(public_path($path)));
                // เลขการ์ดคิดก่อน (อย่าใช้ ++ ใน prop ของคอมโพเนนต์ Blade ประเมินนิพจน์ซ้ำ)
                $showBank = $bankActive || ($payable && $bankMethods->isNotEmpty());
                $showQr = $qrActive || ($payable && $hasQr);
                $qrNo = $showBank ? 2 : 1;
                $transferNo = 1 + (int) $showBank + (int) $showQr;
            @endphp

            @if ($payable && ! $qrActive)
                <x-ui.countdown :seconds="$left" label="ถือที่นั่งไว้ให้อีก" note="ถ้าไม่ชำระภายในเวลานี้ ระบบจะคืนที่นั่ง" class="order-4 split:order-none" />
            @endif
            </div>

            {{-- คอลัมน์ซ้าย: ข้อความแจ้ง + 3 การ์ดวิธีชำระเรียงลงมา --}}
            <div class="contents split:col-start-1 split:row-start-1 split:flex split:min-w-0 split:flex-col split:gap-4" data-pay-main>
            @if ($error)<div class="order-2 split:order-none rounded-control bg-danger-50 p-3 font-semibold text-danger" role="alert" data-pay-error>{{ $error }}</div>@endif
            @if ($info)<div class="order-3 split:order-none rounded-control bg-primary-50 p-3" role="status">{{ $info }}</div>@endif

            @if ($last && ! $active)
                <div class="order-5 split:order-none rounded-card border border-danger bg-danger-50 p-4" role="alert" data-pay-failed>
                    <p class="font-bold text-danger">{{ $failure($last) }}</p>
                    <p class="mt-1 text-sm">ลองใหม่หรือเลือกวิธีอื่นได้ ไม่ต้องจองใหม่ ที่นั่งยังถูกกันไว้ให้</p>
                </div>
            @endif

            @if ($payable || $active)
                <div class="order-6 split:order-none space-y-4" data-pay-methods>
                    @if ($showBank)
                        <x-pay.method-card number="1" title="ชำระผ่านแอปธนาคาร" group="bank" :current="$bankActive">
                            @if ($bankActive)
                                <div class="space-y-3" data-mobile-banking>
                                    <p><span class="font-semibold">รออนุมัติใน{{ $active->method_label }}</span> กดปุ่มด้านล่างเพื่อไปอนุมัติการชำระเงินในแอปธนาคาร เสร็จแล้วระบบจะพากลับมาที่หน้านี้</p>
                                    <x-ui.button variant="orange" block wire:click="goToBank({{ $active->id }})" wire:loading.attr="disabled">ไปอนุมัติที่แอปธนาคาร</x-ui.button>
                                    <x-ui.button variant="outline" block wire:click="check" wire:loading.attr="disabled">ตรวจสอบสถานะ</x-ui.button>
                                    <p class="text-center text-sm text-slate-500">ปิดหน้านี้แล้วกลับมาทีหลังได้ ที่ลิงก์เดิมในอีเมล</p>
                                </div>
                            @endif
                            @if ($payable && $bankMethods->isNotEmpty())
                                <p class="text-sm text-slate-600">{{ $bankActive ? 'หรือเปลี่ยนเป็นแอปธนาคารอื่น' : 'เลือกธนาคาร ระบบจะพาไปอนุมัติในแอป แล้วกลับมาที่หน้านี้' }}</p>
                                <div class="grid grid-cols-3 gap-2 split:max-w-[30rem]" data-bank-grid>{{-- split: จำกัดความกว้างกริด ไทล์ไม่ยืดเกินพอดี (3 คอลัมน์เท่าเดิม) --}}
                                    @foreach ($bankMethods as $key => $m)
                                        <x-pay.bank-tile :method="$key" :label="$m['label']" :current="$bankActive && $active->method === $key" wire:click="choose('{{ $key }}')" wire:loading.attr="disabled" />
                                    @endforeach
                                </div>
                            @endif
                        </x-pay.method-card>
                    @endif

                    @if ($showQr)
                        <x-pay.method-card :number="$qrNo" title="PromptPay สแกน QR" group="promptpay" :current="$qrActive" :icon="$promptpayLogo ? asset($promptpayLogo) : null" icon-alt="PromptPay">
                            @if ($qrActive)
                                <div class="space-y-3 text-center" data-promptpay x-init="$nextTick(() => $el.scrollIntoView({ block: 'nearest', behavior: 'smooth' }))" x-data="{ saved: false, failed: false, async save() { this.saved = false; this.failed = false; try { const img = $refs.qr; if (!img || !img.complete || !img.naturalWidth) { throw new Error('qr not ready'); } const size = 720, pad = 48; const c = document.createElement('canvas'); c.width = size; c.height = size; const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, size, size); g.drawImage(img, pad, pad, size - 2 * pad, size - 2 * pad); const blob = await new Promise((ok, no) => c.toBlob(b => b ? ok(b) : no(new Error('blob')), 'image/png')); const file = new File([blob], 'promptpay-qr.png', { type: 'image/png' }); if (window.matchMedia('(pointer: coarse)').matches && navigator.canShare && navigator.canShare({ files: [file] })) { try { await navigator.share({ files: [file] }); this.saved = true; return; } catch (e) { if (e && e.name === 'AbortError') { return; } } } const url = URL.createObjectURL(blob); const a = document.createElement('a'); a.href = url; a.download = 'promptpay-qr.png'; document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(url), 10000); this.saved = true; } catch (e) { this.failed = true; } } }">
                                    <p class="font-semibold">สแกน QR ด้วยแอปธนาคาร</p>
                                    <img x-ref="qr" src="{{ route('booking.pay.qr', ['token' => $booking->access_token, 'payment' => $active->id]) }}" alt="QR PromptPay สำหรับชำระ {{ number_format($booking->total_amount) }} บาท" width="240" height="240" class="mx-auto size-60 rounded-control border border-slate-200 bg-white p-2">
                                    <x-ui.countdown :seconds="$qrLeft" label="QR หมดอายุใน" note="ชำระแล้วหน้านี้จะอัปเดตเอง ไม่ต้องกดอะไร" />
                                    <div class="space-y-2 rounded-control bg-slate-50 p-3 text-left text-sm" data-qr-help>
                                        <p class="font-semibold">ใช้โทรศัพท์เครื่องนี้ชำระ?</p>
                                        <p>แอปธนาคารสแกนหน้าจอตัวเองไม่ได้ ให้กด "บันทึกภาพ QR" แล้วเปิดแอปธนาคาร เลือกสแกนจากรูปภาพ/อัลบั้ม หรือใช้ปุ่มแอปธนาคารด้านบน</p>
                                        <button type="button" x-on:click="save()" class="btn-line w-full" data-save-qr>บันทึกภาพ QR</button>
                                        <p x-show="saved" x-cloak class="font-semibold text-green-800" role="status">บันทึกภาพ QR แล้ว เปิดแอปธนาคาร แล้วเลือกสแกนจากรูปภาพ/อัลบั้ม</p>
                                        <p x-show="failed" x-cloak class="font-semibold text-danger" role="alert">บันทึกภาพไม่ได้ในเครื่องนี้ ให้ใช้ปุ่มแอปธนาคารด้านบนแทน หรือแคปหน้าจอ</p>
                                    </div>
                                    <x-ui.button variant="outline" block wire:click="check" wire:loading.attr="disabled">ตรวจสอบสถานะ</x-ui.button>
                                    <p class="text-sm text-slate-500">ปิดหน้านี้แล้วกลับมาทีหลังได้ ที่ลิงก์เดิมในอีเมล</p>
                                </div>
                            @elseif ($payable)
                                <p class="text-sm text-slate-600">สแกนจ่ายด้วยแอปธนาคารใดก็ได้ กด "แสดง QR" แล้วสแกนเพื่อชำระ {{ number_format($booking->total_amount) }} บาท</p>
                                <x-ui.button block wire:click="choose('promptpay')" wire:loading.attr="disabled" data-method="promptpay">แสดง QR</x-ui.button>
                            @endif
                        </x-pay.method-card>
                    @endif

                    @if ($payable)
                        <x-pay.method-card :number="$transferNo" title="โอนเงินแล้วแนบสลิป" group="transfer">
                            @if (! $methods)
                                <p class="rounded-control bg-slate-100 p-3">ขณะนี้ยังไม่เปิดชำระเงินออนไลน์ กรุณาโอนเงินและแนบสลิป</p>
                            @endif
                            @if ($bank)
                                <dl class="space-y-1 rounded-control bg-slate-50 p-3" data-transfer-account>
                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">ธนาคาร</dt><dd class="min-w-0 break-words text-right font-semibold">{{ $bank['name'] }}</dd></div>
                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">ชื่อบัญชี</dt><dd class="min-w-0 break-words text-right font-semibold">{{ $bank['account_name'] }}</dd></div>
                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">เลขบัญชี</dt><dd class="text-right text-xl font-bold tabular-nums">{{ $bank['account_no'] }}</dd></div>
                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">ยอดที่ต้องโอน</dt><dd class="text-right font-bold text-primary tabular-nums">{{ number_format($booking->total_amount) }} บาท</dd></div>
                                </dl>
                                <x-copy-box :text="$bank['account_no']" label="คัดลอกเลขบัญชี" btn-class="btn-line w-full" />
                            @else
                                <p class="rounded-control border border-orange/30 bg-orange-50 p-3" data-transfer-contact>ติดต่อร้านเพื่อรับเลขบัญชีก่อนโอนเงิน ยอดที่ต้องชำระ <span class="font-bold">{{ number_format($booking->total_amount) }} บาท</span></p>
                            @endif
                            <p class="text-sm text-slate-600">โอนแล้วกด "แนบสลิป" เพื่อส่งหลักฐานในหน้าสถานะการจอง ทีมงานจะตรวจยอดแล้วยืนยันการจอง</p>
                            <x-ui.button :href="route('booking.show', $booking->access_token).'#pay'" variant="outline" block data-method="transfer">แนบสลิป</x-ui.button>
                        </x-pay.method-card>
                    @endif
                </div>
            @endif
            </div>
        @endif

        @if ($payLayout)<x-contact-line class="order-7 split:order-none split:col-start-1" />@else<x-contact-line />@endif
        <p @class(['text-center text-sm text-slate-500', 'order-8 split:order-none split:col-start-1' => $payLayout])>ลิงก์หน้านี้เป็นของคุณคนเดียว อย่าแชร์ให้ผู้อื่น</p>
    </div>
</div>
