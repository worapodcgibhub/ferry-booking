{{-- Wizard จองเรือ ขั้น 1–3 (mobile-first) ใช้ token/คอมโพเนนต์ x-ui.* จากธีม CI เท่านั้น --}}
<div>
    <x-ui.step-header :step="$position" :total="$total" :tone="$tone" :tones="$tones" :title="$title" />

    <form wire:submit="next" class="space-y-7 px-4 pt-2 pb-32" novalidate>
        @if ($step === 1)
            {{-- ประเภทการเดินทาง --}}
            <fieldset>
                <legend class="mb-2 font-semibold">ประเภทการเดินทาง</legend>
                <div class="grid grid-cols-2 gap-3">
                    <x-ui.radio-card name="tripType" value="round" title="ไป-กลับ" :checked="$tripType === 'round'" wire:model.live="tripType" />
                    <x-ui.radio-card name="tripType" value="oneway" title="เที่ยวเดียว" :checked="$tripType === 'oneway'" wire:model.live="tripType" />
                </div>
            </fieldset>

            {{-- ขาไป: ท่าเรือ (dropdown) → เกาะ (radio) --}}
            <section data-section="outbound" aria-labelledby="leg-out" class="space-y-4">
                <h2 id="leg-out" class="flex items-center gap-2 text-title">
                    <span class="inline-flex size-7 items-center justify-center rounded-full bg-primary-50 text-primary" aria-hidden="true">
                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </span>
                    ขาไป
                </h2>
                <x-ui.select label="ท่าเรือต้นทาง" name="outPortId" wire:model.live="outPortId" :selected="$outPortId"
                             :options="$originPorts->pluck('name', 'id')->all()" placeholder="ยังไม่มีท่าเรือที่เปิดให้บริการ" />
                <fieldset>
                    <legend class="mb-1.5 font-semibold">เกาะปลายทาง</legend>
                    <div class="space-y-2">
                        @forelse ($outIslands as $island)
                            <x-ui.radio-card wire:key="out-island-{{ $island->id }}" name="outIslandId" value="{{ $island->id }}" :title="$island->name"
                                             :checked="$outIslandId === $island->id" wire:model.live="outIslandId" />
                        @empty
                            <p class="rounded-control bg-slate-100 p-3 text-warning text-slate-600">ท่านี้ยังไม่มีเรือไปเกาะ ลองเลือกท่าเรืออื่น</p>
                        @endforelse
                    </div>
                    @error('outIslandId')<x-ui.alert class="mt-2">{{ $message }}</x-ui.alert>@enderror
                </fieldset>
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
                    <fieldset>
                        <legend class="mb-1.5 font-semibold">เกาะต้นทาง</legend>
                        <div class="space-y-2">
                            @foreach ($retIslands as $island)
                                <x-ui.radio-card wire:key="ret-island-{{ $island->id }}" name="retIslandId" value="{{ $island->id }}" :title="$island->name"
                                                 :checked="$retIslandId === $island->id" wire:model.live="retIslandId" />
                            @endforeach
                        </div>
                    </fieldset>
                    <x-ui.select label="ท่าเรือปลายทาง" name="retPortId" wire:model.live="retPortId" :selected="$retPortId"
                                 :options="$retPorts->pluck('name', 'id')->all()" placeholder="เกาะนี้ยังไม่มีเรือกลับเข้าฝั่ง" />
                </section>
            @endif
        @endif

        {{-- ปุ่มนำทาง ติดขอบล่างของกรอบมือถือ --}}
        <div class="fixed inset-x-0 bottom-0 z-20 mx-auto w-full max-w-[480px] border-t border-slate-200 bg-white px-4 pt-3 pb-[calc(env(safe-area-inset-bottom)+0.75rem)]">
            <div class="flex gap-3">
                @if ($step > 1)
                    <x-ui.button variant="outline" wire:click="back" class="flex-1">ย้อนกลับ</x-ui.button>
                @endif
                <x-ui.button type="submit" class="flex-[2]" wire:loading.attr="disabled">ถัดไป</x-ui.button>
            </div>
        </div>
    </form>
</div>
