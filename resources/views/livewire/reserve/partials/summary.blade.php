{{-- หน้าสรุป: ข้อมูลที่เลือก/กรอกทั้งหมด ราคาจาก PriceCalculator ตัวนับเวลา และลิงก์แก้ไขต่อหมวด (ปุ่มชำระเงินอยู่แถบล่าง) --}}
@php
    $legs = array_filter([
        'ขาไป' => [$outRoute, $outTrip],
        'ขากลับ' => $tripType === 'round' ? [$retRoute, $retTrip] : null,
    ]);
    $rows = [
        'ผู้จอง' => [$contactName],
        'เบอร์โทรหลัก' => [\App\Support\ThaiPhone::format($contactPhone)],
        'เบอร์ฉุกเฉิน' => [\App\Support\ThaiPhone::format($emergencyPhone)],
        // อีเมล (แถวแบบ wrap): พอดีข้างป้าย → อยู่บรรทัดเดียว, ไม่พอ → ขึ้นบรรทัดใหม่ทั้งค่าเต็มความกว้าง,
        // ยังไม่พอ → ตัดหลัง @ (<wbr>) ก่อน break-words เหลือไว้กันกรณีส่วนเดียวยาวเกินกล่อง
        'อีเมล' => [new \Illuminate\Support\HtmlString(str_replace('@', '@<wbr>', e($contactEmail))), 'data-email'],
        'มาท่าเรือโดย' => [$arrivalLabels[$arrivalBy] ?? '-'],
    ];
    $ages = collect($childAges)->map(fn ($a) => (int) $a)->join(', ');
@endphp

<div class="space-y-5">
    @if ($summaryNotice)
        <x-ui.alert :variant="$summaryNoticeVariant" title="กรุณาตรวจสอบ" data-summary-notice>{{ $summaryNotice }}</x-ui.alert>
    @endif

    @if ($expired)
        <div class="space-y-3" data-expired>
            <x-ui.alert variant="warning" title="หมดเวลากดชำระเงิน">
                ที่นั่งยังไม่ได้ถูกกันไว้ กด "ต่อเวลา" เพื่อตรวจที่นั่งและราคาล่าสุดอีกครั้ง แล้วจึงชำระเงินได้
            </x-ui.alert>
            <x-ui.button type="button" variant="outline" class="w-full" wire:click="extend" wire:loading.attr="disabled" wire:target="extend">
                ต่อเวลา
            </x-ui.button>
        </div>
    @else
        <x-ui.countdown :seconds="$secondsLeft" label="กดชำระเงินภายใน" wire:key="countdown-{{ $summaryStartedAt }}" />
    @endif

    <section aria-labelledby="sum-trips">
        <div class="mb-1 flex items-center justify-between gap-3">
            <h2 id="sum-trips" class="font-semibold">เที่ยวเรือ</h2>
            <button type="button" wire:click="edit('trips')" class="-mr-2 min-h-11 min-w-11 rounded-control px-2 font-semibold text-primary underline underline-offset-2 hover:bg-primary-50" aria-describedby="sum-trips">แก้ไข</button>
        </div>
        <dl class="divide-y divide-slate-100 rounded-card border border-slate-200">
            @foreach ($legs as $leg => [$route, $trip])
                <div class="px-4 py-3">
                    <dt class="font-semibold">{{ $leg }}</dt>
                    <dd class="text-slate-600">
                        {{ $route?->label }}
                        @if ($trip)<span class="block tabular-nums">{{ thai_date($trip->departs_at) }} เวลา {{ $trip->departs_at->format('H:i') }}–{{ $trip->arrives_at->format('H:i') }}</span>@endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section aria-labelledby="sum-booker">
        <div class="mb-1 flex items-center justify-between gap-3">
            <h2 id="sum-booker" class="font-semibold">ข้อมูลผู้จอง</h2>
            <button type="button" wire:click="edit('booker')" class="-mr-2 min-h-11 min-w-11 rounded-control px-2 font-semibold text-primary underline underline-offset-2 hover:bg-primary-50" aria-describedby="sum-booker">แก้ไข</button>
        </div>
        <dl class="divide-y divide-slate-100 rounded-card border border-slate-200">
            @foreach ($rows as $label => $row)
                @php
                    $wrap = isset($row[1]);
                @endphp
                <div @class(['flex gap-3 px-4 py-2.5', 'flex-wrap gap-y-0.5' => $wrap])>
                    <dt class="w-28 shrink-0 text-slate-500">{{ $label }}</dt>
                    <dd @class(['min-w-0 break-words font-semibold', $wrap ? 'flex-auto' : 'flex-1']) {{ $wrap ? $row[1] : '' }}>{{ $row[0] }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section aria-labelledby="sum-pax">
        <div class="mb-1 flex items-center justify-between gap-3">
            <h2 id="sum-pax" class="font-semibold">ผู้โดยสาร {{ $totalPax }} คน@if ($seatsUsed !== $totalPax) <span class="font-normal text-slate-600" data-seats-used>(ใช้ {{ $seatsUsed }} ที่นั่ง)</span>@endif</h2>
            {{-- ผู้โดยสารแก้ที่หน้าแรกเท่านั้น (ข้อมูลที่กรอกไว้จะหาย จึงถามยืนยันก่อน) --}}
            <a href="{{ $searchUrl }}" data-edit-passengers x-on:click="if (! confirm('ข้อมูลที่กรอกไว้จะหาย ต้องเลือกรอบและกรอกข้อมูลใหม่ ต้องการกลับไปแก้ที่หน้าแรกหรือไม่?')) $event.preventDefault()"
               class="-mr-2 inline-flex min-h-11 min-w-11 items-center justify-center rounded-control px-2 font-semibold text-primary underline underline-offset-2 hover:bg-primary-50" aria-describedby="sum-pax">แก้ไข</a>
        </div>
        <dl class="divide-y divide-slate-100 rounded-card border border-slate-200">
            <div class="flex gap-3 px-4 py-2.5">
                <dt class="w-28 shrink-0 text-slate-500">ผู้ใหญ่</dt>
                <dd class="flex-1 font-semibold" data-pax="adults">{{ $adults }} คน</dd>
            </div>
            <div class="flex gap-3 px-4 py-2.5">
                <dt class="w-28 shrink-0 text-slate-500">เด็ก</dt>
                <dd class="min-w-0 flex-1 font-semibold" data-pax="children">{{ $children > 0 ? "{$children} คน (อายุ {$ages} ปี)" : 'ไม่มี' }}</dd>
            </div>
            <div class="flex gap-3 px-4 py-2.5">
                <dt class="w-28 shrink-0 text-slate-500">สัตว์เลี้ยง</dt>
                <dd class="flex-1 font-semibold">
                    @if ($pet === 'yes')มีสัตว์เลี้ยง <span class="block font-normal text-slate-600">(ชำระเงินเพิ่มหน้าเคาน์เตอร์)</span>@else ไม่มีสัตว์เลี้ยง @endif
                </dd>
            </div>
        </dl>
    </section>

    @if ($quote)
        <section aria-labelledby="sum-price">
            <h2 id="sum-price" class="mb-2 font-semibold">ราคา <span class="font-normal text-slate-500">(ต่อคนต่อเที่ยว)</span></h2>
            {{-- overflow-hidden: แถวยอดรวมพื้นเทาไม่ล้นขอบมนของการ์ด --}}
            <div class="divide-y divide-slate-100 overflow-hidden rounded-card border border-slate-200" data-price-card>
                @foreach ($quote->legs as $direction => $leg)
                    @php
                        // เด็กเล็กที่ซื้อที่นั่ง (ติ๊กเองหรือระบบซื้อให้) แยกบรรทัดจากเด็กตามอายุ ใช้ plan เดียวกับที่คิดเงิน
                        $bought = $quote->plan ? $quote->plan->count(\App\Support\PassengerPlan::BOUGHT) + $quote->plan->count(\App\Support\PassengerPlan::AUTO) : 0;
                        $lines = array_filter([
                            ['ผู้ใหญ่', $leg->adults, $leg->adultPrice],
                            ['เด็ก', $leg->childrenPaid - $bought, $leg->childPrice],
                            ['เด็กเล็กซื้อที่นั่ง (ราคาเด็ก)', $bought, $leg->childPrice],
                            ['เด็กเล็ก (ฟรี นั่งกับผู้ปกครอง)', $leg->childrenFree, 0],
                        ], fn ($l) => $l[1] > 0);
                    @endphp
                    <div class="px-4 py-3" data-price-leg="{{ $direction }}">
                        <h3 class="font-semibold">{{ $direction === 'return' ? 'ขากลับ' : 'ขาไป' }}</h3>
                        <ul class="mt-1 space-y-0.5 text-slate-600">
                            @foreach ($lines as [$label, $count, $unit])
                                <li class="flex justify-between gap-3 tabular-nums">
                                    <span>{{ $label }} {{ $count }} × {{ number_format($unit) }} = {{ number_format($count * $unit) }} บาท</span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-1 flex justify-between font-semibold tabular-nums"><span>รวม{{ $direction === 'return' ? 'ขากลับ' : 'ขาไป' }}</span><span>{{ number_format($leg->amount) }} บาท</span></p>
                    </div>
                @endforeach
                <p class="flex items-baseline justify-between bg-slate-50 px-4 py-3 font-bold tabular-nums" data-total="{{ $quote->total }}">
                    <span>ยอดรวมทั้งหมด</span><span class="text-title text-danger">{{ number_format($quote->total) }} บาท</span>
                </p>
            </div>
            @if ($pet === 'yes')<p class="mt-2 text-sm text-slate-500">ไม่รวมค่าบริการสัตว์เลี้ยง (ชำระที่เคาน์เตอร์)</p>@endif
        </section>
    @endif

    <section aria-labelledby="sum-stay">
        <div class="mb-1 flex items-center justify-between gap-3">
            <h2 id="sum-stay" class="font-semibold">ที่พักให้รถรับ-ส่ง</h2>
            <button type="button" wire:click="edit('stay')" class="-mr-2 min-h-11 min-w-11 rounded-control px-2 font-semibold text-primary underline underline-offset-2 hover:bg-primary-50" aria-describedby="sum-stay">แก้ไข</button>
        </div>
        <dl class="divide-y divide-slate-100 rounded-card border border-slate-200">
            @foreach (['ไปส่งที่' => $dropoffPlace, 'รับกลับที่' => $pickupPlace] as $label => $place)
                <div class="flex gap-3 px-4 py-2.5">
                    <dt class="w-28 shrink-0 text-slate-500">{{ $label }}</dt>
                    <dd class="min-w-0 flex-1 break-words {{ $place !== '' ? 'font-semibold' : 'text-slate-400' }}">{{ $place !== '' ? $place : 'ไม่ระบุ' }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <x-ui.alert variant="info" data-hold-notice>
        ที่นั่งจะถูกกันไว้เมื่อกดชำระเงิน และต้องชำระภายใน {{ (int) config('ferry.hold_minutes') }} นาที
    </x-ui.alert>
</div>
