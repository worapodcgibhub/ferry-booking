{{-- เส้นทางเดียวในตารางเรือ (ดูอย่างเดียว ไม่มีปุ่ม/ลิงก์จอง): ต้องการ $block {route, trips}, $date, $chargeStart, $childMaxAge --}}
@php
    $r = $block['route'];
    $showChild = $chargeStart <= $childMaxAge; // เด็กทุกอายุฟรี = ไม่มีช่วงราคาเด็ก
    // มือถือ (< md): คอลัมน์ความกว้างคงที่ (เวลา | ที่ว่างยืดได้ | ราคา | ราคา) ให้ทุกแถวและหัวตารางเรียงตรงกันและข้อความไม่ตกบรรทัด · md ขึ้นไปใช้สัดส่วนเดิม
    $cols = $showChild
        ? 'grid-cols-[4.75rem_minmax(0,1fr)_3rem_3rem] md:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)]'
        : 'grid-cols-[4.75rem_minmax(0,1fr)_3rem] md:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)_minmax(0,1fr)]';
@endphp
<div data-schedule-route="{{ $r->id }}">
    <div class="px-4 pt-3">
        <h4 class="font-extrabold text-navy">{{ $r->label }}</h4>
        @if ($chargeStart > 0)
            <p class="text-warning text-slate-500" data-free-note>เด็ก {{ $chargeStart > 1 ? '0–'.($chargeStart - 1) : '0' }} ปี ฟรี</p>
        @endif
    </div>
    @if ($block['trips']->isEmpty())
        <p class="px-4 pb-4 pt-2 text-slate-500" data-no-trips>{{ $date ? 'ไม่มีรอบ' : 'เลือกวันเดินทางเพื่อดูรอบเรือ' }}</p>
    @else
        <div class="mt-2 grid {{ $cols }} gap-2 max-md:gap-1.5 px-4 pb-1 text-warning font-bold text-slate-500">
            <span class="max-md:whitespace-nowrap">เวลาออก</span><span class="max-md:whitespace-nowrap">ที่ว่าง</span><span class="text-right max-md:whitespace-nowrap">ผู้ใหญ่</span>
            {{-- มือถือ: "เด็ก" บรรทัดแรก ช่วงอายุเป็นบรรทัดเล็กใต้คำว่าเด็กโดยตั้งใจ · md ขึ้นไป: บรรทัดเดียวเหมือนเดิม --}}
            @if ($showChild)<span class="text-right max-md:whitespace-nowrap">เด็ก <span class="max-md:block max-md:text-[0.7rem] max-md:font-semibold max-md:leading-tight">{{ $chargeStart < $childMaxAge ? $chargeStart.'–'.$childMaxAge : $childMaxAge }} ปี</span></span>@endif
        </div>
        <div class="divide-y border-t">
            @foreach ($block['trips'] as $t)
                <div class="grid {{ $cols }} items-center gap-2 max-md:gap-1.5 px-4 py-2.5" wire:key="t-{{ $t->id }}" data-trip-row>
                    <span class="font-bold tabular-nums max-md:whitespace-nowrap">{{ $t->departs_at->format('H:i') }} น.</span>
                    <span class="text-warning max-md:whitespace-nowrap max-md:text-[0.8125rem] {{ $t->seats_left > 0 && $t->seats_left < 5 ? 'text-danger' : 'text-slate-600' }}">@if ($t->seats_left > 0)เหลือ {{ $t->seats_left }} <span class="max-md:hidden">ที่</span>@else{{ 'เต็ม' }}@endif</span>
                    <span class="text-right font-bold tabular-nums">{{ number_format($t->price) }}</span>
                    @if ($showChild)<span class="text-right font-bold tabular-nums" data-child-price>{{ number_format($r->child_price ?? $t->price) }}</span>@endif
                </div>
            @endforeach
        </div>
    @endif
</div>
