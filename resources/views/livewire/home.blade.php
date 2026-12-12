<div>
    {{-- ภาพปก: เปลี่ยนพร้อมชื่อเกาะ/ปลายทาง/รอบเรือ เมื่อสลับเกาะ --}}
    <section class="relative">
        <div wire:key="cover-{{ $island?->id }}" class="relative h-[26rem] overflow-hidden bg-sea-100 md:h-[30rem]">
            <img data-hero-cover src="{{ $island?->cover_url }}" alt="{{ $island?->name }}" class="absolute inset-0 h-full w-full object-cover">
            {{-- ม่านขาวชั้นเดียวคลุมทั้ง hero (ไล่ซ้าย→ขวา; มือถือไล่บน→ล่าง): ค่าอยู่ที่ .hero-veil ใน app.css (--hero-veil-peak / --hero-veil-end) --}}
            <div class="hero-veil absolute inset-0"></div>
            <div class="relative mx-auto max-w-6xl px-4 pt-8 md:pt-12">
                <h1 class="hero-title text-5xl font-extrabold leading-tight text-navy md:text-7xl">{{ $island?->headline_text ?? 'จองเรือไปเกาะ' }}</h1>
                <div class="mt-2 h-2 w-40 rounded-full bg-sea/80 md:w-64"></div>
                @if ($island?->description)<p class="hero-desc mt-3 max-w-lg text-balance text-lg font-semibold text-navy/80 md:text-xl">{{ $island->description }}</p>@endif
                <a href="{{ route('reserve') }}" class="btn-primary mt-4 min-h-12 px-8 text-lg">จองตั๋ว</a>
            </div>
        </div>

        <div class="relative z-10 mx-auto -mt-28 max-w-6xl px-4">
            {{-- แท็บเกาะ --}}
            <div class="mb-3 flex flex-wrap gap-2">
                @foreach ($islands as $i)
                    <button type="button" wire:click="selectIsland('{{ $i->slug }}')" wire:key="tab-{{ $i->id }}"
                        class="flex items-center gap-2 rounded-card px-5 py-3 text-lg font-extrabold shadow transition {{ $i->id === $island?->id ? 'bg-primary text-white' : 'bg-white text-navy hover:bg-primary-50' }}">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 22V10M12 10C9 9 6 10 4 12M12 10c3-1 6 0 8 2M12 10c0-3-2-5-5-5M12 10c0-3 2-5 5-5"/></svg>
                        {{ $i->name }}
                    </button>
                @endforeach
            </div>

            {{-- การ์ดค้นหา (ตำแหน่งคงที่เมื่อสลับเกาะ) --}}
            <form wire:submit="search" class="card grid grid-cols-2 gap-3 p-4 md:grid-cols-12 md:p-5">
                <div class="col-span-2 md:col-span-3">
                    <label class="label" for="origin">เดินทางจาก</label>
                    <select id="origin" wire:model.live="originId" class="field font-bold">
                        @foreach ($originPorts as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-span-2 -my-2 flex items-end justify-center md:col-span-1 md:my-0">
                    <button type="button" wire:click="swap" class="rounded-full p-2 text-sea hover:bg-sea-50" aria-label="สลับต้นทางปลายทาง" title="สลับต้นทาง/ปลายทาง">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M7 7h13M16 3l4 4-4 4M17 17H4M8 13l-4 4 4 4"/></svg>
                    </button>
                </div>
                <div class="col-span-2 md:col-span-4">
                    <label class="label" for="dest">เดินทางไป</label>
                    <select id="dest" wire:model="destinationId" class="field font-bold">
                        @foreach ($destPorts as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                    </select>
                    @error('destinationId')<p class="err">{{ $message }}</p>@enderror
                </div>
                <div class="col-span-2 md:col-span-4">
                    <label class="label" for="type">ประเภทการเดินทาง</label>
                    <select id="type" wire:model.live="tripType" class="field font-bold">
                        <option value="round">ไป–กลับ</option>
                        <option value="oneway">เที่ยวเดียว</option>
                    </select>
                    @error('tripType')<p class="err">{{ $message }}</p>@enderror
                </div>

                <div class="col-span-1 {{ $tripType === 'round' ? 'md:col-span-3' : 'md:col-span-4' }}">
                    <label class="label" for="d1">วันเดินทาง{{ $tripType === 'round' ? 'ไป' : '' }}</label>
                    <x-ui.date-picker id="d1" model="departDate" :value="$departDate" :min="now()->toDateString()" :max="$maxDate"
                                      :end-model="$tripType === 'round' ? 'returnDate' : null" label="เลือกวันเดินทางไป" />
                    @error('departDate')<p class="err">{{ $message }}</p>@enderror
                </div>
                @if ($tripType === 'round')
                    <div class="col-span-1 md:col-span-3">
                        <label class="label" for="d2">วันเดินทางกลับ</label>
                        <x-ui.date-picker id="d2" model="returnDate" :value="$returnDate" :min="now()->toDateString()" :max="$maxDate"
                                          start-model="departDate" label="เลือกวันเดินทางกลับ" />
                        @error('returnDate')<p class="err">{{ $message }}</p>@enderror
                    </div>
                @endif
                {{-- ผู้โดยสาร: ผู้ใหญ่/เด็ก +/− และอายุเด็กรายคน (ส่งต่อไป /reserve ไม่ถามซ้ำ) --}}
                @php($maxTotal = (int) config('ferry.max_passengers'))
                <div class="col-span-2 md:col-span-6" data-passengers>
                    <span class="label">ผู้โดยสาร</span>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="flex items-center justify-between gap-2 rounded-control border border-slate-200 bg-white px-3 py-2">
                            <div class="min-w-0">
                                <div class="font-bold">ผู้ใหญ่</div>
                                <div class="text-xs text-slate-500">อายุ {{ config('ferry.child_max_age') + 1 }} ปีขึ้นไป</div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <button type="button" wire:click="removeAdult" @disabled($adults <= 1) aria-label="ลดผู้ใหญ่"
                                        class="inline-flex size-10 items-center justify-center rounded-full border border-slate-300 text-lg font-bold text-navy hover:bg-sea-50 disabled:opacity-40">−</button>
                                <span class="w-6 text-center text-lg font-extrabold tabular-nums" data-adults>{{ $adults }}</span>
                                <button type="button" wire:click="addAdult" @disabled($adults + $children >= $maxTotal) aria-label="เพิ่มผู้ใหญ่"
                                        class="inline-flex size-10 items-center justify-center rounded-full border border-slate-300 text-lg font-bold text-navy hover:bg-sea-50 disabled:opacity-40">+</button>
                            </div>
                        </div>
                        <div class="flex items-center justify-between gap-2 rounded-control border border-slate-200 bg-white px-3 py-2">
                            <div class="min-w-0">
                                <div class="font-bold">เด็ก</div>
                                <div class="text-xs text-slate-500">อายุไม่เกิน {{ config('ferry.child_max_age') }} ปี</div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <button type="button" wire:click="removeChild" @disabled($children <= 0) aria-label="ลดเด็ก"
                                        class="inline-flex size-10 items-center justify-center rounded-full border border-slate-300 text-lg font-bold text-navy hover:bg-sea-50 disabled:opacity-40">−</button>
                                <span class="w-6 text-center text-lg font-extrabold tabular-nums" data-children>{{ $children }}</span>
                                <button type="button" wire:click="addChild" @disabled($adults + $children >= $maxTotal) aria-label="เพิ่มเด็ก"
                                        class="inline-flex size-10 items-center justify-center rounded-full border border-slate-300 text-lg font-bold text-navy hover:bg-sea-50 disabled:opacity-40">+</button>
                            </div>
                        </div>
                    </div>
                    @error('adults')<p class="err">{{ $message }}</p>@enderror
                    @if ($children > 0)
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            @foreach ($childAges as $i => $age)
                                <div wire:key="child-age-{{ $i }}">
                                    <label class="label" for="child-age-{{ $i }}">อายุเด็กคนที่ {{ $i + 1 }}</label>
                                    <select id="child-age-{{ $i }}" wire:model="childAges.{{ $i }}" class="field">
                                        <option value="">เลือกอายุ</option>
                                        @for ($a = 0; $a <= config('ferry.child_max_age'); $a++)<option value="{{ $a }}">{{ $a }} ปี</option>@endfor
                                    </select>
                                    @error("childAges.$i")<p class="err">{{ $message }}</p>@enderror
                                    {{-- เด็กเล็ก (ต่ำกว่าอายุเริ่มเก็บเงิน): ติ๊กซื้อที่นั่งราคาเด็กได้ ส่วนที่เกินจำนวนผู้ใหญ่ระบบติ๊กและล็อกให้ (plan()) --}}
                                    @php($status = $childStatuses[$i] ?? null)
                                    @if (in_array($status, ['lap', 'bought', 'auto'], true))
                                        <label class="mt-1.5 flex items-start gap-2 text-sm leading-snug {{ $status === 'auto' ? 'text-slate-500' : 'text-navy' }}" data-buy-seat="{{ $status }}">
                                            @if ($status === 'auto')
                                                <input type="checkbox" checked disabled class="mt-0.5 h-5 w-5 shrink-0" aria-describedby="child-care-hint">
                                            @else
                                                <input type="checkbox" wire:model.live="childBuy.{{ $i }}" class="mt-0.5 h-5 w-5 shrink-0">
                                            @endif
                                            <span>ซื้อที่นั่งให้เด็กคนนี้ (ราคาเด็ก)</span>
                                        </label>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        @if (in_array('auto', $childStatuses, true))
                            <p id="child-care-hint" class="mt-2 text-xs text-slate-500" data-care-hint>ผู้ใหญ่ 1 คนดูแลเด็กเล็กได้ 1 คน เด็กเล็กที่เกินจึงต้องซื้อที่นั่ง</p>
                        @endif
                    @endif
                    @if ($chargeStart > 0)
                        <p class="mt-2 text-xs text-slate-500" data-child-rule>เด็ก {{ $chargeStart > 1 ? '0–'.($chargeStart - 1) : '0' }} ปี ฟรี นั่งกับผู้ปกครอง หรือซื้อที่นั่งราคาเด็กได้</p>
                    @endif
                </div>
                <div class="col-span-2 flex items-end md:col-span-12">
                    <button class="btn-primary w-full py-3.5 text-lg" wire:loading.attr="disabled" wire:target="search">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                        ค้นหาเที่ยวเรือ
                    </button>
                </div>
            </form>
        </div>
    </section>

    {{-- ตารางเรือ (ดูอย่างเดียว ทางเข้าจองมีทางเดียวคือกล่องค้นหา) --}}
    <section id="schedule" class="mx-auto mt-10 max-w-6xl px-4">
        <h2 class="mb-3 text-2xl font-extrabold">ตารางเรือ <span class="whitespace-nowrap">{{ $island?->name }}</span></h2>
        @if (empty($schedule['columns']))
            <div class="card p-6 text-slate-500">ยังไม่มีเส้นทางนี้</div>
        @else
            <div class="grid items-stretch gap-4 md:grid-cols-2">
                @foreach ($schedule['columns'] as $key => $col)
                    <div class="card flex flex-col overflow-hidden" data-schedule-col="{{ $key }}" wire:key="sched-{{ $key }}">
                        <p class="bg-sea-150 px-4 py-2 font-bold">{{ $col['title'] }}@if ($col['date']) · {{ thai_date($col['date']) }}@endif</p>
                        @if ($col['primary'])
                            @include('livewire.partials.schedule-route', ['block' => $col['primary'], 'date' => $col['date']])
                        @else
                            <p class="p-4 text-slate-500" data-no-route>ยังไม่มีเที่ยว{{ $col['title'] }}ของเส้นทางนี้</p>
                        @endif
                        @foreach ($col['others'] as $other)
                            <div class="mt-2 border-t pt-1" data-other-route>@include('livewire.partials.schedule-route', ['block' => $other, 'date' => $col['date']])</div>
                        @endforeach
                    </div>
                @endforeach
            </div>
            @if ($schedule['otherCount'] > 0)
                <button type="button" wire:click="toggleOtherRoutes" data-other-routes-toggle
                        class="mt-3 inline-flex min-h-11 items-center gap-1 font-bold text-primary underline">
                    {{ $showOtherRoutes ? 'ซ่อนเส้นทางอื่น' : 'ดูเส้นทางอื่นของ'.$island?->name.' ('.$schedule['otherCount'].')' }}
                </button>
            @endif
        @endif
    </section>

    {{-- คู่มือท่าเรือ --}}
    <section id="ports" class="mx-auto mt-10 max-w-6xl px-4">
        <h2 class="mb-3 text-2xl font-extrabold">คู่มือท่าเรือ</h2>
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($guidePorts as $p)
                <div class="card flex gap-4 p-4" wire:key="p-{{ $p->id }}">
                    <div class="flex h-24 w-24 shrink-0 items-center justify-center rounded-control bg-sea-100 text-sea">
                        <svg class="h-10 w-10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s7-5.5 7-11a7 7 0 1 0-14 0c0 5.5 7 11 7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-lg font-extrabold">{{ $p->name }}</h3>
                        <p class="text-sm text-slate-600">{{ $p->location }}</p>
                        @if ($p->boarding_point)<p class="mt-1 text-sm"><b>{{ $p->boarding_point }}</b>@if($p->note) · {{ $p->note }}@endif</p>@endif
                        @if ($p->map_url)<a href="{{ $p->map_url }}" target="_blank" rel="noopener" class="mt-1 inline-block text-sm font-semibold text-primary underline">ดูแผนที่</a>@endif
                    </div>
                </div>
            @endforeach
        </div>
    </section>
</div>
