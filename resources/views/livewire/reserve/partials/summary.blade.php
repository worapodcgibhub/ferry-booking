{{--
    หน้าสรุป (คอลัมน์ซ้าย): ข้อมูลที่เลือก/กรอกทั้งหมด และลิงก์แก้ไขต่อหมวด
    ตัวนับเวลาและราคา/ยอดรวมอยู่ใน partials/summary-aside (คอลัมน์ขวา) ปุ่มชำระเงินอยู่แถบปุ่มนำทาง
    มือถือ: wrapper เป็น contents ลูกเป็นแถวของฟอร์ม (flex-col gap-5) order-1..8 เรียงเหมือนเดิม:
      แจ้งเตือน 1 · ตัวนับเวลา 2 · เที่ยวเรือ 3 · ผู้จอง 4 · ผู้โดยสาร 5 · ราคา 6 · ที่พัก 7 · กันที่นั่ง 8
--}}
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

<div class="contents split:col-start-1 split:row-start-1 split:flex split:min-w-0 split:flex-col split:gap-5" data-wizard-main>
    @if ($summaryNotice)
        <x-ui.alert :variant="$summaryNoticeVariant" title="กรุณาตรวจสอบ" data-summary-notice class="order-1 split:order-none">{{ $summaryNotice }}</x-ui.alert>
    @endif

    <section aria-labelledby="sum-trips" class="order-3 split:order-none">
        <div class="mb-1 flex items-center justify-between gap-3">
            <h2 id="sum-trips" class="font-semibold">เที่ยวเรือ</h2>
            <button type="button" wire:click="edit('trips')" class="-mr-2 min-h-11 min-w-11 rounded-control px-2 font-semibold text-primary underline underline-offset-2 hover:bg-primary-50" aria-describedby="sum-trips">แก้ไข</button>
        </div>
        <dl class="divide-y divide-slate-100 rounded-card border border-slate-200">
            @foreach ($legs as $leg => [$route, $trip])
                <div class="px-4 py-3">
                    <dt class="font-semibold">{{ $leg }}</dt>
                    <dd class="text-slate-600">
                        @if ($route){{ port_name($route->origin->name) }} → {{ port_name($route->destination->name) }}@endif
                        @if ($trip)<span class="block tabular-nums">{{ date_numeric($trip->departs_at) }} เวลา {{ $trip->departs_at->format('H:i') }}–{{ $trip->arrives_at->format('H:i') }}</span>@endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section aria-labelledby="sum-booker" class="order-4 split:order-none">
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

    <section aria-labelledby="sum-pax" class="order-5 split:order-none">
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

    <section aria-labelledby="sum-stay" class="order-7 split:order-none">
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

    <x-ui.alert variant="info" data-hold-notice class="order-8 split:order-none">
        ที่นั่งจะถูกกันไว้เมื่อกดชำระเงิน และต้องชำระภายใน {{ (int) config('ferry.hold_minutes') }} นาที
    </x-ui.alert>
</div>
