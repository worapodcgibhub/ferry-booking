<div>
    <a href="{{ route('admin.bookings') }}" class="text-sm font-semibold text-primary">‹ รายการจอง</a>
    <div class="mt-2 mb-4 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-extrabold">{{ $b->reference }}</h1>
        <span class="badge {{ ['pending' => 'bg-amber-100 text-amber-800', 'confirmed' => 'bg-green-100 text-green-800', 'cancelled' => 'bg-slate-200', 'expired' => 'bg-slate-200'][$b->booking_status] }}">สถานะการจอง: {{ $b->booking_status_label }}</span>
        <span class="badge {{ ['unpaid' => 'bg-slate-200', 'submitted' => 'bg-sky-100 text-sky-800', 'verified' => 'bg-green-100 text-green-800', 'rejected' => 'bg-danger-50 text-danger'][$b->payment_status] }}">การชำระเงิน: {{ $b->payment_status_label }}</span>
    </div>

    @foreach ($b->onlinePayments->where('status', 'refund_required') as $rp)
        <div data-refund-alert class="mb-3 rounded-control border-2 border-danger bg-danger-50 p-3" role="alert" wire:key="refund-{{ $rp->id }}">
            <p class="font-extrabold text-danger">ต้องคืนเงิน {{ number_format($rp->amount_baht) }} บาท ให้ลูกค้า</p>
            <p class="text-sm">{{ \App\Models\OnlinePayment::REFUND_REASONS[$rp->refund_reason] ?? 'ต้องตรวจสอบ' }} · รหัส charge <span class="font-mono">{{ $rp->charge_id }}</span> · คืนเงินใน Omise Dashboard ด้วยตนเอง แล้วกดบันทึกด้านล่าง (ลูกค้าได้รับอีเมลแจ้งแล้ว)</p>
            @if (auth()->user()->isOwner())
            <div class="mt-2 flex flex-wrap gap-2">
                <input wire:model="refundNotes.{{ $rp->id }}" maxlength="500" class="field max-w-xs" placeholder="เลขอ้างอิง/หมายเหตุการคืนเงิน" aria-label="เลขอ้างอิงการคืนเงิน">
                <button wire:click="markRefunded({{ $rp->id }})" wire:confirm="ยืนยันว่าคืนเงินให้ลูกค้าแล้ว?" class="btn-primary">บันทึกว่าคืนเงินแล้ว</button>
            </div>
            @else
            <p class="mt-2 text-sm font-semibold" data-owner-only-note>การบันทึกว่าคืนเงินแล้ว ทำได้เฉพาะเจ้าของระบบ</p>
            @endif
        </div>
    @endforeach
    @foreach ($b->payments->where('status', 'duplicate_transfer') as $dp)
        <div data-transfer-alert class="mb-3 rounded-control border-2 border-danger bg-danger-50 p-3" role="alert" wire:key="dup-{{ $dp->id }}">
            <p class="font-extrabold text-danger">มีการโอนซ้ำ ต้องตรวจ/คืนเงิน (ลูกค้าจ่ายออนไลน์สำเร็จแล้ว และแนบสลิปโอน {{ number_format($dp->reported_amount) }} บาทด้วย)</p>
            <p class="text-sm">ตรวจว่าเงินโอนเข้าบัญชีจริงไหม ถ้าเข้าจริงให้โอนคืนลูกค้า แล้วบันทึกด้านล่าง · การจองยืนยันแล้วด้วยการจ่ายออนไลน์ ไม่ต้องยืนยันซ้ำ <a target="_blank" href="{{ route('admin.slip', $dp) }}" class="font-semibold text-primary underline">เปิดสลิป</a></p>
            @if (auth()->user()->isOwner())
            <div class="mt-2 flex flex-wrap gap-2">
                <input wire:model="transferNotes.{{ $dp->id }}" maxlength="500" class="field max-w-xs" placeholder="เลขอ้างอิง/หมายเหตุการตรวจหรือคืนเงิน" aria-label="หมายเหตุการตรวจโอนซ้ำ">
                <button wire:click="markTransferHandled({{ $dp->id }})" wire:confirm="ยืนยันว่าตรวจ/คืนเงินโอนซ้ำแล้ว?" class="btn-primary">บันทึกว่าตรวจ/คืนเงินแล้ว</button>
            </div>
            @else
            <p class="mt-2 text-sm font-semibold" data-owner-only-note>การบันทึกผลการตรวจ ทำได้เฉพาะเจ้าของระบบ</p>
            @endif
        </div>
    @endforeach

    @if ($flash)<div class="mb-3 rounded-control bg-green-50 p-3 font-semibold text-green-800">{{ $flash }}</div>@endif
    @if ($error)<div class="mb-3 rounded-control bg-danger-50 p-3 font-semibold text-danger">{{ $error }}</div>@endif
    @php
        // บรรทัดหมายเหตุที่เกิดจากอีเมลล้ม แสดงรวมเป็นแถบเตือนเดียว ส่วนหมายเหตุอื่นแสดงในการ์ดตามปกติ
        $mailFailed = \App\Services\BookingService::MAIL_FAILED;
        $noteLines = preg_split('/\R/u', (string) $b->staff_note, -1, PREG_SPLIT_NO_EMPTY);
        $mailLines = array_values(array_filter($noteLines, fn ($l) => str_starts_with($l, $mailFailed)));
        $otherNote = trim(implode("
", array_filter($noteLines, fn ($l) => ! str_starts_with($l, $mailFailed))));
    @endphp
    @if ($mailLines)
        <div role="alert" class="mb-3 rounded-control bg-amber-100 p-3 font-semibold text-amber-800">
            {{ $mailFailed }}
            <ul class="mt-1 list-disc pl-5 text-sm font-normal">@foreach ($mailLines as $l)<li>{{ trim(substr($l, strlen($mailFailed)), ' ()') }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="card p-4">
            <h2 class="mb-2 font-extrabold">ผู้จองและรอบเรือ</h2>
            <p>{{ $b->contact_name }} · {{ $b->contact_phone }} · {{ $b->contact_email }}</p>
            <p class="text-sm text-slate-500">จองเมื่อ {{ datetime_numeric($b->created_at) }}@if($b->expires_at && $b->booking_status === 'pending') · กำหนดแจ้งโอน {{ datetime_numeric($b->expires_at) }}@endif</p>
            @foreach ($b->legs as $leg)
                <div class="mt-3 rounded-control bg-sea-50 p-3 text-sm">
                    <b>{{ $leg->direction === 'return' ? 'ขากลับ' : 'ขาไป' }}:</b> {{ $leg->trip->route->label }}<br>
                    {{ date_numeric($leg->trip->departs_at) }} ออก {{ $leg->trip->departs_at->format('H:i') }} น. · ท่าขึ้นเรือ {{ $leg->trip->route->origin->name }}<br>
                    @include('livewire.partials.leg-price-lines', ['leg' => $leg])
                    <b>รวมขานี้ {{ number_format($leg->amount) }} บาท</b> ({{ $leg->people() }} คน · {{ (int) $leg->passengers }} ที่นั่ง)
                </div>
            @endforeach
            <p class="mt-3 text-lg font-extrabold">ยอดรวม <span class="text-danger">{{ number_format($b->total_amount) }} บาท</span> ({{ $b->passengers }} คน)</p>
            @if ($otherNote !== '')<p class="mt-2 whitespace-pre-line text-sm">หมายเหตุทีมงาน: {{ $otherNote }}</p>@endif
        </div>

        <div class="card p-4">
            @php($paidOnline = $b->onlinePayments->first(fn ($o) => $o->status === 'verified'))
            <h2 class="mb-2 font-extrabold">{{ $paidOnline && $b->payments->isEmpty() ? 'การชำระเงิน' : 'การแจ้งโอนและสลิป' }}</h2>
            @forelse ($b->payments as $p)
                <div class="mb-3 rounded-control border p-3 text-sm" wire:key="pay-{{ $p->id }}">
                    <div>แจ้งยอด <b>{{ number_format($p->reported_amount) }} บาท</b> {{ $p->reported_amount === $b->total_amount ? '(ตรงกับยอดจอง)' : '(ไม่ตรงกับยอดจอง '.number_format($b->total_amount).')' }}</div>
                    <div>เวลาโอน {{ datetime_numeric($p->transferred_at) }} · แจ้งเมื่อ {{ datetime_numeric($p->created_at) }}</div>
                    <div>สถานะ: <b>{{ ['submitted' => 'รอตรวจยอด', 'verified' => 'ตรวจแล้ว', 'rejected' => 'ขอหลักฐานใหม่', 'duplicate_transfer' => 'โอนซ้ำ ต้องตรวจ/คืนเงิน', 'transfer_refunded' => 'ตรวจ/คืนเงินโอนซ้ำแล้ว'][$p->status] ?? $p->status }}</b>@if($p->reviewer) โดย {{ $p->reviewer->name }}@endif</div>
                    @if ($p->review_note)<div class="text-danger">เหตุผล: {{ $p->review_note }}</div>@endif
                    <a target="_blank" href="{{ route('admin.slip', $p) }}" class="btn-line mt-2 !py-1.5 text-sm">เปิดสลิป</a>
                </div>
            @empty
                @if ($paidOnline)
                    <p class="font-semibold text-green-800" data-paid-online>ชำระออนไลน์ ({{ $paidOnline->method_label }}) {{ number_format($paidOnline->amount_baht) }} บาท@if ($paidOnline->paid_at) · {{ datetime_numeric($paidOnline->paid_at) }}@endif</p>
                @else
                    <p class="text-slate-500">ลูกค้ายังไม่แจ้งโอน</p>
                @endif
            @endforelse

            @if ($b->booking_status === 'pending' && $b->payment_status === 'submitted')
                <div class="mt-3 space-y-2 border-t pt-3">
                    <p class="text-sm font-semibold">ตรวจว่าเงินเข้าบัญชีตรงยอดแล้ว จึงกดยืนยัน</p>
                    <button wire:click="confirm" wire:confirm="ยืนยันว่าตรวจเงินเข้าบัญชีแล้ว?" class="btn-primary w-full" wire:loading.attr="disabled">ยืนยันการจอง</button>
                    <label class="label" for="evidence-reason">เหตุผลที่ยอดไม่ตรง (ลูกค้าจะเห็น) <span class="text-danger">*</span></label>
                    <textarea id="evidence-reason" wire:model="evidenceReason" rows="2" class="field" placeholder="เช่น โอนมา 100 บาท ยอดจริง 900 บาท กรุณาแนบสลิปใหม่"></textarea>
                    <button wire:click="requestEvidence" class="btn-line w-full">ยอดไม่ตรง · ขอหลักฐานใหม่</button>
                </div>
            @endif
        </div>
    </div>

    @if ($b->onlinePayments->isNotEmpty())
        <div class="card mt-4 p-4" data-online-payments>
            <h2 class="mb-2 font-extrabold">การชำระเงินออนไลน์ (Omise)</h2>
            @foreach ($b->onlinePayments as $op)
                <div class="mb-2 rounded-control border p-3 text-sm" wire:key="op-{{ $op->id }}">
                    <div><b>{{ $op->method_label }}</b> · {{ number_format($op->amount_baht) }} บาท · สถานะ <b>{{ \App\Models\OnlinePayment::STATUS_LABELS[$op->status] ?? $op->status }}</b></div>
                    <div class="text-slate-500">สร้างเมื่อ {{ datetime_numeric($op->created_at) }}@if($op->paid_at) · จ่ายเมื่อ {{ datetime_numeric($op->paid_at) }}@endif@if($op->failure_code) · เหตุ {{ $op->failure_code }}@endif</div>
                    <div class="font-mono text-xs text-slate-500">{{ $op->charge_id ?? 'ยังไม่มี charge' }} · Omise: {{ $op->gateway_status ?? '-' }}</div>
                    @if ($op->status === 'refunded')
                        <div class="text-green-800">คืนเงินแล้ว {{ datetime_numeric($op->refunded_at) }} โดย {{ $op->refunder?->name ?? '-' }} · {{ $op->refund_note }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if ($line)
        <div class="card mt-4 p-4">
            <h2 class="mb-2 font-extrabold">ข้อความสำหรับส่ง LINE (เจ้าหน้าที่ส่งเอง)</h2>
            <x-copy-box :text="$line" label="คัดลอกข้อความ" :rows="8" :visible="true" />
        </div>
    @endif

    @if (in_array($b->booking_status, ['pending', 'confirmed']))
        <div class="card mt-4 p-4">
            <h2 class="mb-2 font-extrabold">ยกเลิกการจอง</h2>
            <p class="mb-2 text-sm text-slate-500">ยกเลิกแล้วระบบจะคืนที่นั่งครบทุกขา (ครั้งเดียว)</p>
            <label class="label" for="cancel-reason">เหตุผลการยกเลิก (บันทึกภายใน ลูกค้าไม่เห็น)</label>
            <input id="cancel-reason" wire:model="cancelReason" class="field mb-2" placeholder="เช่น ลูกค้าขอยกเลิกทางโทรศัพท์">
            <button wire:click="cancelBooking" wire:confirm="ยืนยันยกเลิกการจองนี้?" class="btn-line !border-danger !text-danger">ยกเลิกการจอง</button>
        </div>
    @endif
</div>
