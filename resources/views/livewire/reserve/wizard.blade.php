{{--
    Wizard จองเรือ (mobile-first) ใช้ token/คอมโพเนนต์ x-ui.* จากธีม CI เท่านั้น
    Responsive: ต่ำกว่าจุดเปลี่ยน split หน้าตาเดิมทุกอย่าง · ตั้งแต่ split ทุกขั้น = เนื้อหา/ฟอร์มซ้าย + คอลัมน์ขวา (sticky ตั้งแต่ lg)
      ขั้น 1-2 (R1, R2): ขวา = สรุปค่าค้นหา + รอบที่เลือก + ปุ่มนำทาง
      ขั้น 3 (R2): ขวา = ตัวนับเวลา + ราคา/ยอดรวม (data-total) + ปุ่มชำระเงิน
    ย้ายตำแหน่งด้วย CSS เท่านั้น ไม่ render ส่วนใดซ้ำ (E2E หา element เป็นตัวเดียว)
    มือถือขั้น 3: ฟอร์มเป็น flex-col และใช้ order จัดลำดับให้เหมือนเดิม (ตัวนับเวลาและราคาอยู่ใน DOM ของคอลัมน์ขวา)
--}}
<div class="split:rounded-card split:border split:border-slate-200 split:bg-white split:shadow-sm">
    {{-- ป้ายขั้น x/4 ทุกหน้า --}}
    <x-ui.step-header :step="$header['step']" :total="$header['total']" :tone="$tone" :tones="$header['tones']" :title="$title" class="split:px-6 split:pt-5" />
    @if ($step === 2)
        <p class="-mt-1 flex items-center gap-1.5 px-4 pb-2 text-sm text-slate-500 split:px-6" data-flow-position>
            <span class="inline-flex items-center gap-1 text-green">
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                เส้นทางและรอบเรือ
            </span>
        </p>
    @endif

    @if ($notice)
        <div class="px-4 pt-2 split:px-6"><x-ui.alert title="กรุณาเลือกรอบใหม่">{{ $notice }}</x-ui.alert></div>
    @endif

    {{-- ตรวจไม่ผ่าน: เลื่อนและโฟกัสไปช่องแรกที่ผิด (ตามลำดับในฟอร์ม) หลังหน้าอัปเดตเสร็จ --}}
    <div x-data x-on:scroll-to-error.window="$nextTick(() => { const el = document.querySelector('[aria-invalid=\'true\'], [data-field-error]'); if (!el) return; el.scrollIntoView({ block: 'center', behavior: 'smooth' }); if (el.matches('input, select, textarea')) el.focus({ preventScroll: true }); })" hidden></div>
    {{--
        มือถือ: ขั้น 1 flex gap-7 (order ย้ายสรุปค่าค้นหาขึ้นบนสุด) · ขั้น 2 space-y-7 เดิม · ขั้น 3 flex gap-5 (order ย้ายตัวนับเวลา/ราคามาตำแหน่งเดิม)
        แถบปุ่มมือถือ (R2b): ขั้น 1 และ 3 ติดล่างสูง ~60px (ปุ่ม 44px) เว้นท้ายฟอร์ม pb-28 (editing มีปุ่ม "กลับไปหน้าสรุป" เพิ่ม pb-40)
        ขั้น 2 ไม่ติดล่าง: แถบปุ่มอยู่ท้ายฟอร์ม (pb-8)
        split ขึ้นไปทุกขั้น: grid สองคอลัมน์ ซ้าย minmax(0,1fr) ขวา 280px (lg: 360px)
    --}}
    <form wire:submit="next" @class([
        'px-4 pt-2',
        'flex flex-col gap-7' => $step === 1,
        ($editing ? 'pb-40' : 'pb-28') => $step === 1,
        'space-y-7 pb-8 split:space-y-0' => $step === 2,
        'flex flex-col gap-5 pb-28' => $step === 3,
        'split:grid split:grid-cols-[minmax(0,1fr)_280px] split:items-start split:gap-x-6 split:px-6 split:pb-6 lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-x-8',
    ]) novalidate>
        @if ($step === 1)
            {{-- คอลัมน์ซ้าย: ขาไป/ขากลับ (มือถือ: contents = ลูกเป็นแถวของฟอร์มตรงๆ เหมือนเดิม) --}}
            <div class="contents split:col-start-1 split:row-start-1 split:flex split:min-w-0 split:flex-col split:gap-7" data-wizard-main>
            {{-- ขาไป --}}
            <section data-section="outbound" aria-labelledby="leg-out" class="space-y-4">
                <h2 id="leg-out" class="flex items-center gap-2 text-title">
                    <span class="inline-flex size-7 items-center justify-center rounded-full bg-primary-50 text-primary" aria-hidden="true">
                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </span>
                    ขาไป
                </h2>
                @include('livewire.reserve.partials.route-strip', ['route' => $outRoute])
                <x-ui.date-field label="วันเดินทางขาไป" name="outDate" :value="$outDate" :min="$today" :max="$maxDate" wire:model.live="outDate" />
                @include('livewire.reserve.partials.slots', [
                    'heading' => 'รอบเรือขาไป', 'slots' => $outSlots, 'action' => 'pickOutbound', 'field' => 'outTripId', 'key' => 'out',
                ])
            </section>

            {{-- ขากลับ (ไป-กลับ): แสดงรอบทันที เลือกก่อนหรือหลังขาไปก็ได้ (เลือกขาไปแล้ว รอบที่ออกก่อนเรือขาไปถึงกดไม่ได้) --}}
            @if ($tripType === 'round')
                <section data-section="return" aria-labelledby="leg-ret" class="space-y-4 border-t border-slate-100 pt-6">
                    <h2 id="leg-ret" class="flex items-center gap-2 text-title">
                        <span class="inline-flex size-7 items-center justify-center rounded-full bg-sea-50 text-slot" aria-hidden="true">
                            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5M11 6l-6 6 6 6"/></svg>
                        </span>
                        ขากลับ
                    </h2>
                    @if ($outTrip)
                        <p class="flex items-center gap-2 text-sm text-slate-600" data-out-arrival>
                            <svg class="size-4 shrink-0 text-green" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            <span>ขาไป {{ date_numeric($outTrip->departs_at) }} ออก {{ $outTrip->departs_at->format('H:i') }} ถึง{{ $arrivalPlace }} {{ $outTrip->arrives_at->format('H:i') }}</span>
                        </p>
                    @endif
                    @include('livewire.reserve.partials.route-strip', ['route' => $retRoute])
                    <x-ui.date-field label="วันเดินทางขากลับ" name="retDate" :value="$retDate" :min="$outDate ?: $today" :max="$maxDate" wire:model.live="retDate" />
                    {{-- ขากลับที่เลือกไว้ถูกล้างเพราะขาไป/วันไปที่แก้ใหม่: แจ้งเหตุผลทันที (กดถัดไปโดยไม่เลือกใหม่ กล่องนี้คือ error ของขากลับ) --}}
                    @if ($retResetReason)
                        @php($retResetIsError = $errors->first('retTripId') === $retResetReason)
                        <x-ui.alert variant="warning" data-ret-reset :data-field-error="$retResetIsError">{{ $retResetReason }}</x-ui.alert>
                    @endif
                    @include('livewire.reserve.partials.slots', [
                        'heading' => 'รอบเรือขากลับ', 'slots' => $retSlots, 'action' => 'pickReturn', 'field' => 'retTripId', 'key' => 'ret',
                        'shownAbove' => $retResetReason,
                    ])
                </section>
            @endif
            </div>
        @endif

        @if ($step === 2)
            @include('livewire.reserve.partials.booker')
        @endif

        @if ($step === 3)
            @include('livewire.reserve.partials.summary')
        @endif

        {{--
            คอลัมน์ขวา (split ขึ้นไป): sticky เฉพาะ lg ขึ้นไปที่จอสูง ≥50rem (จอเตี้ยเป็น static เลื่อนหน้าปกติ ไม่มีแถบเลื่อนซ้อน)
            มือถือ: contents = ไม่มีกล่อง ลูกเป็นแถวของฟอร์มตรงๆ (ปุ่มนำทาง fixed ล่างจอเหมือนเดิม)
        --}}
        <div class="contents split:col-start-2 split:row-start-1 split:flex split:flex-col split:gap-4 [@media(min-height:50rem)]:lg:sticky [@media(min-height:50rem)]:lg:top-20" data-wizard-aside>
            @if ($step === 1 && $outRoute)
                {{-- ค่าค้นหาจากหน้าแรก (เส้นทาง วัน ผู้โดยสาร) พร้อมปุ่มแก้ไขกลับหน้าแรก: element เดียว มือถืออยู่บนสุด split อยู่ขวา --}}
                <div class="order-first split:order-none">
                    @include('livewire.reserve.partials.search-summary')
                </div>
            @elseif ($step === 2 && $outRoute)
                {{-- ขั้น 2: สรุปค่าค้นหาเฉพาะ split (มือถือขั้นนี้ไม่เคยมี) ไม่มีปุ่ม "แก้ไข" กลับหน้าแรก (ข้อมูลที่กรอกจะหาย) --}}
                <div class="hidden split:block">
                    @include('livewire.reserve.partials.search-summary', ['editSearch' => false])
                </div>
            @endif
            @if ($step === 3)
                {{-- ขั้น 3: ตัวนับเวลา + ราคา/ยอดรวม (มือถือ order ไปตำแหน่งเดิมในรายการสรุป) --}}
                @include('livewire.reserve.partials.summary-aside')
            @endif
            @if ($step < 3 && $outRoute)
                {{-- รอบที่เลือก (เฉพาะ split: มือถือเห็นสถานะรอบที่ปุ่มรอบเรืออยู่แล้ว) ใช้ $outTrip/$retTrip ที่โหลดอยู่แล้ว ไม่เพิ่ม query --}}
                <section class="hidden rounded-card border border-slate-200 bg-white px-4 py-3 split:block" aria-labelledby="sel-trips" data-selected-trips>
                    <h2 id="sel-trips" class="text-sm font-semibold text-slate-600">รอบที่เลือก</h2>
                    <dl class="mt-2 space-y-2 text-sm">
                        @foreach (array_filter(['ขาไป' => [$outTrip, 'out'], 'ขากลับ' => $tripType === 'round' ? [$retTrip, 'ret'] : null]) as $legLabel => [$legTrip, $legKey])
                            <div data-selected-trip="{{ $legKey }}">
                                <dt class="text-slate-500">{{ $legLabel }}</dt>
                                <dd class="font-semibold text-navy tabular-nums">
                                    @if ($legTrip)
                                        {{ date_numeric($legTrip->departs_at) }} · {{ $legTrip->departs_at->format('H:i') }} → {{ $legTrip->arrives_at->format('H:i') }}
                                    @else
                                        <span class="font-normal text-slate-500">ยังไม่เลือก</span>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endif

        {{-- ปุ่มนำทาง ติดขอบล่างของกรอบมือถือ (node เดียวทุกขนาดจอ: split ขึ้นไปอยู่ในคอลัมน์ขวาแบบ static ปุ่มเรียงลง ปุ่มหลักอยู่บน) --}}
        {{-- มือถือ: ขั้น 1/3 ติดล่าง (บรรทัดเดียว ปุ่มสูง 44px) · ขั้น 2 ไม่ติดล่าง อยู่ท้ายฟอร์ม (R2b) --}}
        <div @class([
            'mx-auto w-full max-w-[480px] split:static split:z-auto split:max-w-none split:rounded-card split:border split:border-slate-200 split:bg-white split:p-4',
            'fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white px-4 pt-2 pb-[calc(env(safe-area-inset-bottom)+0.5rem)]' => $step !== 2,
            'static max-split:mt-7' => $step === 2,
        ]) data-wizard-nav>
            {{-- มาจากลิงก์ "แก้ไข" บนหน้าสรุป หรือถูกส่งกลับตอนกดชำระเงิน/ต่อเวลา: กลับไปหน้าสรุปได้ทันที (เซิร์ฟเวอร์ตรวจทุกขั้นซ้ำ ไม่ผ่านจะพาไปหน้าที่ต้องแก้) --}}
            @if ($editing && $step < 3)
                <x-ui.button variant="outline" block class="mb-2 max-split:!min-h-11 max-split:!py-2" wire:key="nav-back-to-summary"
                             wire:click="backToSummary" wire:loading.attr="disabled" wire:target="backToSummary" data-back-to-summary>
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                    กลับไปหน้าสรุป
                </x-ui.button>
            @endif
            <div class="flex gap-3 split:flex-col-reverse">
                @if ($step > 1)
                    {{-- มือถือ: ปุ่มย้อนกลับพอดีตัวอักษร อยู่ซ้าย ปุ่มหลักยืดเต็มที่เหลือ · split: เรียงแนวตั้งเต็มความกว้างเหมือนเดิม --}}
                    <x-ui.button variant="outline" wire:click="back" class="flex-none max-split:!min-h-11 max-split:!px-4 max-split:!py-2">ย้อนกลับ</x-ui.button>
                @endif
                {{--
                    wire:loading.attr ล้าง disabled ออกหลังโหลดเสร็จ (ทำหลัง morph บน node เดิม)
                    ปุ่มที่กดไม่ได้จึงต้องเป็นคนละ node (wire:key ต่างกัน) และไม่มี wire:loading
                --}}
                @if ($step === 3 && $expired)
                    {{-- หมดเวลา: ปุ่มที่กดไม่ได้เป็นคนละ node และไม่มี wire:loading (ไม่งั้นจะลบ disabled หลัง morph) ต้องกดต่อเวลาก่อน --}}
                    <x-ui.button type="button" class="flex-1 max-split:!min-h-11 max-split:!py-2" wire:key="nav-pay-expired" disabled>ชำระเงิน</x-ui.button>
                @elseif ($step === 3)
                    {{--
                        กันกดซ้ำฝั่งเบราว์เซอร์: Alpine flag ตั้งทันทีที่กด (ก่อนคำขอออก) และปลดเมื่อคำขอจบ
                        ถ้าพาไปหน้าการจอง flag ค้างไว้ ปุ่มจึงกดไม่ได้จนเปลี่ยนหน้า ฝั่งเซิร์ฟเวอร์กันด้วย idempotency key
                    --}}
                    <x-ui.button type="button" class="flex-1 max-split:!min-h-11 max-split:!py-2" wire:key="nav-pay"
                                 x-data="{ busy: false }" x-on:click="if (busy) return; busy = true; $wire.pay().finally(() => busy = false)"
                                 x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="pay">
                        ชำระเงิน
                    </x-ui.button>
                @else
                    <x-ui.button type="submit" class="flex-1 max-split:!min-h-11 max-split:!py-2" wire:key="nav-next" wire:loading.attr="disabled">
                        {{ $step === 2 ? 'ตรวจสอบข้อมูล' : 'ถัดไป' }}
                    </x-ui.button>
                @endif
            </div>
        </div>
        </div>
    </form>
</div>
