{{-- Wizard จองเรือ (mobile-first) ใช้ token/คอมโพเนนต์ x-ui.* จากธีม CI เท่านั้น --}}
<div>
    {{-- ขั้นข้อมูลผู้จอง: ป้ายแสดงหน้าย่อย n/6 และบอกตำแหน่งขั้นของทั้ง flow เป็นบรรทัดรอง --}}
    <x-ui.step-header :step="$header['step']" :total="$header['total']" :tone="$tone" :tones="$header['tones']" :title="$title" />
    @if ($step === 4)
        <p class="-mt-1 flex items-center gap-1.5 px-4 pb-2 text-sm text-slate-500" data-flow-position>
            <span>ขั้นที่ {{ $position }} จาก {{ $total }}</span>
            <span aria-hidden="true">·</span>
            <span class="inline-flex items-center gap-1 text-green">
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                เส้นทางและรอบเรือ
            </span>
        </p>
    @endif

    @if ($notice)
        <div class="px-4 pt-2"><x-ui.alert title="กรุณาเลือกรอบใหม่">{{ $notice }}</x-ui.alert></div>
    @endif

    <form wire:submit="next" @class(['space-y-7 px-4 pt-2', $editing && $step < 5 ? 'pb-48' : 'pb-32']) novalidate>
        @if ($step === 1)
            {{-- ประเภทการเดินทาง --}}
            <fieldset>
                <legend class="mb-2 font-semibold">ประเภทการเดินทาง</legend>
                <div class="grid grid-cols-2 gap-3">
                    <x-ui.radio-card name="tripType" value="round" title="ไป-กลับ" :checked="$tripType === 'round'" wire:model.live="tripType" />
                    <x-ui.radio-card name="tripType" value="oneway" title="เที่ยวเดียว" :checked="$tripType === 'oneway'" wire:model.live="tripType" />
                </div>
            </fieldset>

            {{-- ทิศของขาแรก --}}
            <fieldset>
                <legend class="mb-2 font-semibold">ทิศทางการเดินทาง</legend>
                <div class="grid grid-cols-2 gap-3">
                    <x-ui.radio-card name="direction" value="to_island" title="ออกจากฝั่ง" :checked="$direction === 'to_island'" wire:model.live="direction" />
                    <x-ui.radio-card name="direction" value="from_island" title="ออกจากเกาะ" :checked="$direction === 'from_island'" wire:model.live="direction" />
                </div>
            </fieldset>

            {{-- ขาไป: ต้นทาง → ปลายทาง (ออกจากฝั่ง = ท่าเรือแล้วเกาะ, ออกจากเกาะ = เกาะแล้วท่าเรือ) --}}
            <section data-section="outbound" aria-labelledby="leg-out" class="space-y-4">
                <h2 id="leg-out" class="flex items-center gap-2 text-title">
                    <span class="inline-flex size-7 items-center justify-center rounded-full bg-primary-50 text-primary" aria-hidden="true">
                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </span>
                    ขาไป
                </h2>
                @if ($direction === 'from_island')
                    @include('livewire.reserve.partials.island-radios', ['label' => 'เกาะต้นทาง', 'name' => 'outIslandId', 'islands' => $outIslands, 'selected' => $outIslandId, 'empty' => 'ยังไม่มีเกาะที่มีเรือเข้าฝั่ง'])
                    @include('livewire.reserve.partials.port-select', ['label' => 'ท่าเรือปลายทาง', 'name' => 'outPortId', 'ports' => $outPorts, 'selected' => $outPortId, 'placeholder' => 'เกาะนี้ยังไม่มีเรือเข้าฝั่ง'])
                @else
                    @include('livewire.reserve.partials.port-select', ['label' => 'ท่าเรือต้นทาง', 'name' => 'outPortId', 'ports' => $outPorts, 'selected' => $outPortId, 'placeholder' => 'ยังไม่มีท่าเรือที่เปิดให้บริการ'])
                    @include('livewire.reserve.partials.island-radios', ['label' => 'เกาะปลายทาง', 'name' => 'outIslandId', 'islands' => $outIslands, 'selected' => $outIslandId, 'empty' => 'ท่านี้ยังไม่มีเรือไปเกาะ ลองเลือกท่าเรืออื่น'])
                @endif
            </section>

            {{-- ขากลับ: เกาะ (radio) → ท่าเรือ (dropdown) เฉพาะไป-กลับ --}}
            @if ($tripType === 'round')
                <section data-section="return" aria-labelledby="leg-ret" class="space-y-4 border-t border-slate-100 pt-6">
                    <h2 id="leg-ret" class="flex items-center gap-2 text-title">
                        <span class="inline-flex size-7 items-center justify-center rounded-full bg-sea-50 text-slot" aria-hidden="true">
                            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5M11 6l-6 6 6 6"/></svg>
                        </span>
                        ขากลับ
                    </h2>
                    @if ($direction === 'from_island')
                        @include('livewire.reserve.partials.port-select', ['label' => 'ท่าเรือต้นทาง', 'name' => 'retPortId', 'ports' => $retPorts, 'selected' => $retPortId, 'placeholder' => 'ยังไม่มีท่าเรือที่เปิดให้บริการ'])
                        @include('livewire.reserve.partials.island-radios', ['label' => 'เกาะปลายทาง', 'name' => 'retIslandId', 'islands' => $retIslands, 'selected' => $retIslandId, 'empty' => 'ท่านี้ยังไม่มีเรือไปเกาะ ลองเลือกท่าเรืออื่น'])
                    @else
                        @include('livewire.reserve.partials.island-radios', ['label' => 'เกาะต้นทาง', 'name' => 'retIslandId', 'islands' => $retIslands, 'selected' => $retIslandId, 'empty' => 'ยังไม่มีเกาะที่มีเรือกลับเข้าฝั่ง'])
                        @include('livewire.reserve.partials.port-select', ['label' => 'ท่าเรือปลายทาง', 'name' => 'retPortId', 'ports' => $retPorts, 'selected' => $retPortId, 'placeholder' => 'เกาะนี้ยังไม่มีเรือกลับเข้าฝั่ง'])
                    @endif
                </section>
            @endif
        @endif

        @if ($step === 2)
            @include('livewire.reserve.partials.route-strip', ['route' => $outRoute])
            <x-ui.date-field label="วันเดินทางขาไป" name="outDate" :value="$outDate" :min="$today" :max="$maxDate" wire:model.live="outDate" />
            @include('livewire.reserve.partials.slots', [
                'heading' => 'รอบเรือขาไป', 'slots' => $outSlots, 'action' => 'pickOutbound', 'field' => 'outTripId', 'key' => 'out',
            ])
        @endif

        @if ($step === 3)
            @if ($outTrip)
                <p class="flex items-center gap-2 text-sm text-slate-600">
                    <svg class="size-4 shrink-0 text-green" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    <span>ขาไป {{ thai_date($outTrip->departs_at) }} ออก {{ $outTrip->departs_at->format('H:i') }} ถึง{{ $arrivalPlace }} {{ $outTrip->arrives_at->format('H:i') }}</span>
                </p>
            @endif
            @include('livewire.reserve.partials.route-strip', ['route' => $retRoute])
            <x-ui.date-field label="วันเดินทางขากลับ" name="retDate" :value="$retDate" :min="$outDate ?: $today" :max="$maxDate" wire:model.live="retDate" />
            @include('livewire.reserve.partials.slots', [
                'heading' => 'รอบเรือขากลับ', 'slots' => $retSlots, 'action' => 'pickReturn', 'field' => 'retTripId', 'key' => 'ret',
            ])
        @endif

        @if ($step === 4)
            @include('livewire.reserve.partials.booker')
        @endif

        @if ($step === 5)
            @include('livewire.reserve.partials.summary')
        @endif

        {{-- ปุ่มนำทาง ติดขอบล่างของกรอบมือถือ --}}
        <div class="fixed inset-x-0 bottom-0 z-20 mx-auto w-full max-w-[480px] border-t border-slate-200 bg-white px-4 pt-3 pb-[calc(env(safe-area-inset-bottom)+0.75rem)]">
            {{-- มาจากลิงก์ "แก้ไข" บนหน้าสรุป หรือถูกส่งกลับตอนกดชำระเงิน/ต่อเวลา: กลับไปหน้าสรุปได้ทันที (เซิร์ฟเวอร์ตรวจทุกขั้นซ้ำ ไม่ผ่านจะพาไปหน้าที่ต้องแก้) --}}
            @if ($editing && $step < 5)
                <x-ui.button variant="outline" block class="mb-3" wire:key="nav-back-to-summary"
                             wire:click="backToSummary" wire:loading.attr="disabled" wire:target="backToSummary" data-back-to-summary>
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                    กลับไปหน้าสรุป
                </x-ui.button>
            @endif
            <div class="flex gap-3">
                @if ($step > 1)
                    <x-ui.button variant="outline" wire:click="back" class="flex-1">ย้อนกลับ</x-ui.button>
                @endif
                {{--
                    wire:loading.attr ล้าง disabled ออกหลังโหลดเสร็จ (ทำหลัง morph บน node เดิม)
                    ปุ่มที่กดไม่ได้จึงต้องเป็นคนละ node (wire:key ต่างกัน) และไม่มี wire:loading
                --}}
                @if ($step === 5 && $expired)
                    {{-- หมดเวลา: ปุ่มที่กดไม่ได้เป็นคนละ node และไม่มี wire:loading (ไม่งั้นจะลบ disabled หลัง morph) ต้องกดต่อเวลาก่อน --}}
                    <x-ui.button type="button" class="flex-[2]" wire:key="nav-pay-expired" disabled>ชำระเงิน</x-ui.button>
                @elseif ($step === 5)
                    {{--
                        กันกดซ้ำฝั่งเบราว์เซอร์: Alpine flag ตั้งทันทีที่กด (ก่อนคำขอออก) และปลดเมื่อคำขอจบ
                        ถ้าพาไปหน้าการจอง flag ค้างไว้ ปุ่มจึงกดไม่ได้จนเปลี่ยนหน้า ฝั่งเซิร์ฟเวอร์กันด้วย idempotency key
                    --}}
                    <x-ui.button type="button" class="flex-[2]" wire:key="nav-pay"
                                 x-data="{ busy: false }" x-on:click="if (busy) return; busy = true; $wire.pay().finally(() => busy = false)"
                                 x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="pay">
                        ชำระเงิน
                    </x-ui.button>
                @else
                    <x-ui.button type="submit" class="flex-[2]" wire:key="nav-next" wire:loading.attr="disabled">
                        {{ $step === 4 && $sub === 6 ? 'ตรวจสอบข้อมูล' : 'ถัดไป' }}
                    </x-ui.button>
                @endif
            </div>
        </div>
    </form>
</div>
