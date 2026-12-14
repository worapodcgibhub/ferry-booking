@php
    $status = $booking->booking_status;
    $payment = $booking->payment_status;
    $open = $booking->isOpenForPayment();
    $title = ['confirmed' => 'ยืนยันการจองแล้ว', 'cancelled' => 'การจองถูกยกเลิก', 'expired' => 'หมดเวลาแจ้งโอน'][$status] ?? 'ส่งคำขอจองแล้ว';
    $next = match (true) {
        $status === 'confirmed' => 'มาถึงท่าก่อนเรือออกอย่างน้อย 30 นาที แล้วแจ้งเลขจองกับเจ้าหน้าที่',
        $status !== 'pending' => 'หากยังต้องการเดินทาง กรุณาจองใหม่',
        $payment === 'submitted' => 'รอทีมงานตรวจยอดเงินเข้าบัญชี ยังไม่ต้องทำอะไรเพิ่ม',
        $payment === 'rejected' => 'ตรวจยอดอีกครั้ง แล้วแนบสลิปใหม่',
        $bank !== null => 'โอนเงินตามยอด แล้วแนบสลิปในหน้านี้',
        default => 'สอบถามช่องทางโอนเงินกับทีมงาน แล้วแนบสลิปในหน้านี้',
    };
    // ขั้นของการจอง (เป็นลำดับจริง): current = ขั้นที่กำลังรออยู่ นับจาก 0
    $steps = ['ส่งคำขอ', 'โอนเงิน', 'ตรวจยอด', 'ยืนยัน'];
    $current = match (true) {
        $status === 'confirmed' => 3,
        $status !== 'pending' => null,
        $payment === 'submitted' => 2,
        default => 1,
    };
    // จัดหน้าอย่างเดียว (R3b) เงื่อนไขเดียวกับ $payLayout ของหน้าชำระเงิน + ต้องมีฟอร์มแนบสลิป (#pay):
    //   ตั้งแต่ split = สองคอลัมน์ ซ้าย A (หัวเรื่อง/ความคืบหน้า) แถว 1 + B (ชำระ/โอน/ฟอร์ม/ที่เหลือ) แถว 2 · ขวา = เส้นตาย + ตั๋ว (กินสองแถว)
    //   DOM คงลำดับเดิม A → ขวา → B (มือถือ flex-col เรียงเหมือนเดิมทุกอย่าง ไม่ใช้ order) · สถานะอื่น: คอลัมน์เดียวกลางจอ max-w-2xl
    $twoCol = $status === 'pending' && $open && $payment !== 'submitted'
        && ! $booking->onlinePayments->contains(fn ($p) => in_array($p->status, ['refund_required', 'refunded'], true));
@endphp
<div class="flex min-h-dvh flex-col split:min-h-0" @if ($status === 'pending') wire:poll.15s @endif>
  <div class="flex flex-1 flex-col split:rounded-card split:border split:border-slate-200 split:bg-white split:shadow-sm" data-status-card>
    {{-- split ขึ้นไป: โลโก้อยู่ใน header เว็บไซต์แล้ว แถบนี้เหลือลิงก์ "ค้นหาการจองอื่น" (แบบเดียวกับหน้าชำระเงิน R2c) --}}
    <header class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 split:justify-end split:px-6">
        <a href="{{ route('home') }}" class="flex items-center gap-2 split:hidden rounded-small focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
            <x-ship-logo class="size-8" />
            <span class="text-title">เรือไปเกาะ</span>
        </a>
        <a href="{{ route('booking.lookup') }}" class="rounded-small text-sm font-semibold text-primary underline focus-visible:outline-2 focus-visible:outline-primary">ค้นหาการจองอื่น</a>
    </header>

    <div @class([
        'flex flex-1 flex-col gap-4 px-4 py-5',
        'split:grid split:grid-cols-[minmax(0,1fr)_300px] split:grid-rows-[auto_1fr] split:items-start split:gap-x-6 split:gap-y-4 split:px-6 split:pb-6 lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-x-8' => $twoCol,
        'split:mx-auto split:w-full split:max-w-2xl split:px-6' => ! $twoCol,
    ]) data-status-layout="{{ $twoCol ? 'split' : 'single' }}">
      <div @class(['space-y-4', 'split:col-start-1 split:row-start-1' => $twoCol]) data-status-main>
        <div>
            <h1 class="text-2xl font-bold">{{ $title }}</h1>
            <p class="mt-1 text-slate-600"><span class="font-semibold text-navy">ขั้นต่อไป:</span> {{ $next }}</p>
        </div>

        @if ($current !== null)
            <ol class="grid grid-cols-4" data-progress-current="{{ $current }}" aria-label="ความคืบหน้าการจอง">
                @foreach ($steps as $i => $label)
                    @php($done = $i < $current || $status === 'confirmed')
                    <li class="relative flex flex-col items-center gap-1 text-center text-xs" @if ($i === $current) aria-current="step" @endif>
                        @if ($i > 0)<span aria-hidden="true" class="absolute top-3.5 right-1/2 h-0.5 w-full {{ $i <= $current ? 'bg-green' : 'bg-slate-200' }}"></span>@endif
                        <span aria-hidden="true" @class([
                            'relative z-10 flex size-7 items-center justify-center rounded-full text-sm font-bold',
                            'bg-green text-white' => $done,
                            'bg-orange text-white ring-4 ring-orange-50' => ! $done && $i === $current,
                            'border-2 border-slate-200 bg-white text-slate-500' => ! $done && $i !== $current,
                        ])>{{ $done ? '✓' : $i + 1 }}</span>
                        <span class="{{ $i === $current && ! $done ? 'font-bold text-navy' : 'text-slate-600' }}">{{ $label }}@if ($done)<span class="sr-only"> เสร็จแล้ว</span>@endif</span>
                    </li>
                @endforeach
            </ol>
        @endif
      </div>

      {{-- คอลัมน์ขวา (split): เส้นตาย + ตั๋ว · sticky เฉพาะ lg บนจอสูง ≥50rem แบบเดียวกับขั้น 3 (ไม่มีแถบเลื่อนซ้อน) --}}
      <div @class(['space-y-4', 'split:col-start-2 split:row-span-2 split:row-start-1 [@media(min-height:50rem)]:lg:sticky [@media(min-height:50rem)]:lg:top-20' => $twoCol]) data-status-aside>
        @if ($open)
            <div data-deadline="{{ $booking->expires_at->timestamp }}">
                @php($left = max(0, (int) now()->diffInSeconds($booking->expires_at)))
                @php($deadlineNote = 'แนบสลิปก่อน '.datetime_numeric($booking->expires_at).' น. ถ้าเลยเวลา ระบบจะคืนที่นั่ง')
                {{-- เกิน 2 ชั่วโมง (เช่น ช่วงส่งหลักฐานใหม่) นับเป็นนาที:วินาทีอ่านยาก บอกเป็นชั่วโมงแทน --}}
                @if ($left >= 7200)
                    <x-ui.countdown :time="intdiv($left, 3600).' ชั่วโมง'" label="เหลือเวลาประมาณ" :note="$deadlineNote" />
                @else
                    <x-ui.countdown :seconds="$left" label="เหลือเวลาแจ้งโอน" :note="$deadlineNote" />
                @endif
            </div>
        @endif

        @include('livewire.partials.booking-ticket', ['booking' => $booking])
      </div>

      <div @class(['space-y-4', 'split:col-start-1 split:row-start-2' => $twoCol]) data-status-rest>

        @php($paidOnline = $booking->onlinePayments->first(fn ($p) => $p->status === 'verified'))
        @php($refundDue = $booking->onlinePayments->first(fn ($p) => in_array($p->status, ['refund_required', 'refunded'], true)))
        @if ($refundDue)
            @php($dupOnly = $refundDue->refund_reason === 'duplicate')
            <div class="rounded-card border p-4 {{ $dupOnly ? 'border-amber-400 bg-amber-50' : 'border-danger bg-danger-50' }}" role="alert" data-refund-notice>
                @if ($dupOnly)
                    <p class="font-bold text-amber-900">การจองยืนยันแล้ว รายการชำระซ้ำ {{ number_format($refundDue->amount_baht) }} บาท จะได้รับเงินคืน</p>
                @else
                    <p class="font-bold text-danger">ได้รับเงิน {{ number_format($refundDue->amount_baht) }} บาท แล้ว แต่ยืนยันการจองนี้ไม่ได้</p>
                @endif
                <p class="mt-1">{{ \App\Models\OnlinePayment::REFUND_REASONS[$refundDue->refund_reason] ?? 'ต้องตรวจสอบการชำระเงิน' }}</p>
                <p class="mt-1">{{ $refundDue->status === 'refunded' ? 'ทีมงานคืนเงินให้คุณแล้วเมื่อ '.datetime_numeric($refundDue->refunded_at).' น.' : ($refundDue->refund_reason === 'departed' ? 'ทีมงานจะตรวจสอบและติดต่อกลับ ไม่ต้องจ่ายซ้ำ' : 'ทีมงานจะคืนเงินให้เต็มจำนวน ไม่ต้องจ่ายซ้ำ') }}</p>
            </div>
        @endif

        @if ($message && $paidOnline)
            <p class="rounded-card bg-green-50 p-4 font-semibold text-green-800" role="status" data-paid-online-notice>{{ $message }}</p>
        @endif

        @if ($status === 'confirmed' && $paidOnline)
            <p class="rounded-card bg-green-50 p-4">ได้รับชำระเงินออนไลน์แล้ว การจองยืนยันเรียบร้อย เราส่งอีเมลยืนยันพร้อมเลขจองไปที่ <span class="font-semibold break-words" data-email>{{ email_wbr($booking->contact_email) }}</span></p>
        @elseif ($status === 'confirmed')
            <p class="rounded-card bg-green-50 p-4">ทีมงานตรวจยอดและยืนยันแล้ว เราส่งอีเมลยืนยันพร้อมเลขจองไปที่ <span class="font-semibold break-words" data-email>{{ email_wbr($booking->contact_email) }}</span></p>
        @elseif ($status !== 'pending')
            <div class="rounded-card bg-slate-100 p-4">
                @if ($status === 'expired')
                    <p>การจองนี้หมดเวลาแจ้งโอน{{ $booking->expires_at ? 'เมื่อ '.datetime_numeric($booking->expires_at).' น.' : '' }} ระบบคืนที่นั่งแล้ว ลิงก์นี้แจ้งโอนไม่ได้อีก</p>
                @else
                    <p>การจองนี้ถูกยกเลิกและคืนที่นั่งแล้ว</p>
                @endif
                <x-ui.button :href="route('reserve')" block class="mt-3">จองใหม่</x-ui.button>
            </div>
        @elseif ($payment === 'submitted')
            <p class="rounded-card bg-primary-50 p-4" role="status">เรารับสลิปแล้ว ขณะนี้รอทีมงานตรวจยอด เมื่อยืนยันแล้วจะส่งอีเมลไปที่ <span class="font-semibold break-words" data-email>{{ email_wbr($booking->contact_email) }}</span></p>
        @else
            @if ($payment === 'rejected')
                @php($last = $booking->payments->first())
                <div class="rounded-card border border-danger bg-danger-50 p-4" role="alert">
                    <p class="font-bold text-danger">ทีมงานแจ้งว่ายอดไม่ตรง / ขอหลักฐานใหม่</p>
                    @if ($last?->review_note)<p class="mt-1">เหตุผล: {{ $last->review_note }}</p>@endif
                </div>
            @endif

            @if ($open && \App\Payments\Methods::enabled())
                <section class="rounded-card border-2 border-primary p-4" data-pay-online>
                    <h2 class="text-title">ชำระเงินออนไลน์</h2>
                    <p class="mt-1 text-slate-600">PromptPay หรือแอปธนาคาร ยืนยันการจองอัตโนมัติเมื่อชำระสำเร็จ</p>
                    <x-ui.button :href="route('booking.pay', $booking->access_token)" variant="orange" block class="mt-3">ชำระเงินออนไลน์</x-ui.button>
                </section>
            @endif

            @if ($bank)
                <section data-transfer-box class="rounded-card border-2 border-primary p-4">
                    <h2 class="font-bold">โอนเงินเข้าบัญชีนี้</h2>
                    <p class="text-3xl font-bold text-primary tabular-nums">{{ number_format($booking->total_amount) }} บาท</p>
                    <dl class="mt-3 space-y-1">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">ธนาคาร</dt><dd class="text-right font-semibold">{{ $bank['name'] }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">ชื่อบัญชี</dt><dd class="text-right font-semibold">{{ $bank['account_name'] }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">เลขบัญชี</dt><dd class="text-right text-xl font-bold tabular-nums">{{ $bank['account_no'] }}</dd></div>
                    </dl>
                    <x-copy-box class="mt-3" :text="$bank['account_no']" label="คัดลอกเลขบัญชี" btn-class="btn-line w-full" />
                </section>
            @else
                <p class="rounded-card border border-orange/30 bg-orange-50 p-4">ติดต่อร้านเพื่อรับเลขบัญชีก่อนโอนเงิน ยอดที่ต้องชำระ <span class="font-bold">{{ number_format($booking->total_amount) }} บาท</span></p>
            @endif

            @if ($open)
                <form wire:submit="submitPayment" id="pay" class="space-y-4 rounded-card border border-slate-200 p-4"
                      x-data="{ maxBytes: {{ (int) config('ferry.slip_max_kb') * 1024 }}, tooBig: false, failed: false }"
                      x-on:livewire-upload-start="failed = false" x-on:livewire-upload-error="failed = true">
                    <h2 class="text-title">แจ้งโอนและแนบสลิป</h2>
                    @if ($message)<div class="rounded-control bg-danger-50 p-3 font-semibold text-danger" role="alert">{{ $message }}</div>@endif
                    <x-ui.input label="ยอดที่โอน (บาท)" name="amount" type="number" min="1" inputmode="numeric" wire:model="amount" />
                    <x-ui.datetime-field label="วันและเวลาที่โอน" name="transferredAt" :value="$transferredAt" :max="now()->format('Y-m-d\TH:i')" wire:model.live="transferredAt" />
                    <div>
                        <label class="mb-1.5 block font-semibold" for="slip">สลิปการโอน</label>
                        <input id="slip" type="file" wire:model="slip" accept=".jpg,.jpeg,.png,.pdf" aria-describedby="slip-hint"
                               x-on:change="tooBig = ($event.target.files[0]?.size ?? 0) > maxBytes; failed = false"
                               class="block w-full rounded-control border border-dashed border-slate-300 p-3 text-sm file:mr-3 file:rounded-small file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:font-semibold file:text-primary focus-visible:outline-2 focus-visible:outline-primary">
                        <p id="slip-hint" class="mt-1 text-sm text-slate-500">ไฟล์ JPG, PNG หรือ PDF ขนาดไม่เกิน {{ config('ferry.slip_max_kb') / 1024 }} MB</p>
                        <p wire:loading wire:target="slip" class="text-sm text-slate-500" role="status">กำลังอัปโหลดสลิป…</p>
                        {{-- ไฟล์ที่ถูกปฏิเสธตอนอัปโหลดทำให้ค่า slip ว่าง ถ้าให้เซิร์ฟเวอร์ตอบหลังกดส่งจะกลายเป็น "กรุณาแนบสลิป" จึงคงข้อความขนาดไฟล์ไว้ฝั่งหน้าจอ --}}
                        <p class="err" role="alert" data-slip-too-big x-show="tooBig" x-cloak>ไฟล์ใหญ่เกิน {{ config('ferry.slip_max_kb') / 1024 }} MB — ลองถ่ายภาพหน้าจอสลิปแทน ไฟล์จะเล็กกว่า แล้วเลือกใหม่</p>
                        <p class="err" role="alert" data-slip-upload-failed x-show="failed && !tooBig" x-cloak>อัปโหลดสลิปไม่สำเร็จ (ไฟล์อาจใหญ่เกิน {{ config('ferry.slip_max_kb') / 1024 }} MB หรือสัญญาณไม่ดี) ลองถ่ายภาพหน้าจอสลิปแทน ไฟล์จะเล็กกว่า แล้วลองใหม่</p>
                        @error('slip')<p class="err" x-show="!tooBig && !failed">{{ $message }}</p>@enderror
                    </div>
                    <x-ui.button type="submit" variant="orange" block wire:loading.attr="disabled" wire:target="submitPayment,slip">ส่งสลิปแจ้งโอน</x-ui.button>
                </form>
            @endif

            <section class="rounded-card bg-slate-100 p-4">
                <p class="font-semibold">ถ้าโอนทีหลัง ให้กลับมาที่หน้านี้ภายใน {{ datetime_numeric($booking->expires_at) }} น.</p>
                <p class="mt-1 text-sm text-slate-600">เก็บลิงก์นี้ไว้ หรือกลับมาที่ <a href="{{ route('booking.lookup') }}" class="font-semibold text-primary underline">ตรวจสอบการจอง / แจ้งโอนเงิน</a> แล้วกรอกเลขจอง {{ $booking->reference }} กับเบอร์โทรหรืออีเมลที่ใช้จอง</p>
                <x-copy-box class="mt-3" :text="route('booking.show', $booking->access_token)" label="คัดลอกลิงก์หน้านี้" btn-class="btn-line w-full" />
            </section>
        @endif

        <x-contact-line />

        <x-ui.button :href="route('home')" variant="outline" block>กลับหน้าแรก</x-ui.button>
        <p class="text-center text-sm text-slate-500">ลิงก์หน้านี้เป็นของคุณคนเดียว อย่าแชร์ให้ผู้อื่น</p>
      </div>
    </div>
  </div>

    <footer class="border-t border-slate-200 pt-4 split:border-t-0 split:pt-2">
        <p class="mx-auto max-w-6xl px-4 pb-3 text-sm text-slate-500"><a class="underline" href="{{ route('login') }}">สำหรับเจ้าหน้าที่</a></p>
        <x-cover-credits />
    </footer>
</div>
