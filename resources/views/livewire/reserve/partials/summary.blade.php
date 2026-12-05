{{-- หน้าพักของขั้นสรุป: แสดงข้อมูลที่เลือก/กรอกทั้งหมด ยังไม่สร้างการจองจริงและยังไม่คิดราคา --}}
@php
    $legs = array_filter([
        'ขาไป' => [$outRoute, $outTrip],
        'ขากลับ' => $tripType === 'round' ? [$retRoute, $retTrip] : null,
    ]);
    $rows = [
        'ผู้จอง' => [$contactName],
        'เบอร์โทรหลัก' => [\App\Support\ThaiPhone::format($contactPhone)],
        'เบอร์ฉุกเฉิน' => [\App\Support\ThaiPhone::format($emergencyPhone)],
        'อีเมล' => [$contactEmail],
        'มาท่าเรือโดย' => [$arrivalLabels[$arrivalBy] ?? '-'],
    ];
    $ages = collect($childAges)->map(fn ($a) => $a.' ปี')->join(', ');
@endphp

<div class="space-y-5">
    <section aria-labelledby="sum-trips">
        <h2 id="sum-trips" class="mb-2 font-semibold">เที่ยวเรือ</h2>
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
        <h2 id="sum-booker" class="mb-2 font-semibold">ข้อมูลผู้จอง</h2>
        <dl class="divide-y divide-slate-100 rounded-card border border-slate-200">
            @foreach ($rows as $label => [$value])
                <div class="flex gap-3 px-4 py-2.5">
                    <dt class="w-28 shrink-0 text-slate-500">{{ $label }}</dt>
                    <dd class="min-w-0 flex-1 break-words font-semibold">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section aria-labelledby="sum-pax">
        <h2 id="sum-pax" class="mb-2 font-semibold">ผู้โดยสาร {{ $totalPax }} คน</h2>
        <dl class="divide-y divide-slate-100 rounded-card border border-slate-200">
            <div class="flex gap-3 px-4 py-2.5">
                <dt class="w-28 shrink-0 text-slate-500">ผู้ใหญ่</dt>
                <dd class="flex-1 font-semibold">ผู้ใหญ่ {{ $adults }} คน</dd>
            </div>
            <div class="flex gap-3 px-4 py-2.5">
                <dt class="w-28 shrink-0 text-slate-500">เด็ก</dt>
                <dd class="flex-1 font-semibold">
                    @if ($children > 0)เด็ก {{ $children }} คน <span class="block font-normal text-slate-600">อายุ {{ $ages }}</span>@else ไม่มี @endif
                </dd>
            </div>
            <div class="flex gap-3 px-4 py-2.5">
                <dt class="w-28 shrink-0 text-slate-500">สัตว์เลี้ยง</dt>
                <dd class="flex-1 font-semibold">
                    @if ($pet === 'yes')มีสัตว์เลี้ยง <span class="block font-normal text-slate-600">(ชำระเงินเพิ่มหน้าเคาน์เตอร์)</span>@else ไม่มีสัตว์เลี้ยง @endif
                </dd>
            </div>
        </dl>
    </section>

    <section aria-labelledby="sum-stay">
        <h2 id="sum-stay" class="mb-2 font-semibold">ที่พักให้รถรับ-ส่ง</h2>
        <dl class="divide-y divide-slate-100 rounded-card border border-slate-200">
            @foreach (['ไปส่งที่' => $dropoffPlace, 'รับกลับที่' => $pickupPlace] as $label => $place)
                <div class="flex gap-3 px-4 py-2.5">
                    <dt class="w-28 shrink-0 text-slate-500">{{ $label }}</dt>
                    <dd class="min-w-0 flex-1 break-words {{ $place !== '' ? 'font-semibold' : 'text-slate-400' }}">{{ $place !== '' ? $place : 'ไม่ระบุ' }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <p class="rounded-control bg-orange-50 p-3 text-warning text-navy">
        ข้อมูลครบแล้ว ส่วนยืนยันการจองและชำระเงินจะเปิดให้ใช้ในขั้นถัดไปของการพัฒนา กดย้อนกลับเพื่อแก้ไขข้อมูลได้
    </p>
</div>
