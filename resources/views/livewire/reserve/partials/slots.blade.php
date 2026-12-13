{{-- ปุ่มรอบเรือกริด 2 คอลัมน์: จำนวนรอบในหัวข้อนับจากรอบจริงของวันนั้นในฐานข้อมูล --}}
<section aria-labelledby="slots-{{ $key }}">
    <h2 id="slots-{{ $key }}" class="mb-3 font-semibold">{{ $heading }} ({{ $slots->count() }} รอบต่อวัน)</h2>
    @if ($slots->isEmpty())
        <p class="rounded-control bg-slate-100 p-4 text-slate-600">วันที่เลือกยังไม่มีรอบเรือ ลองเลือกวันอื่น</p>
    @else
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-3">{{-- lg: คอลัมน์ซ้ายของ wizard กว้างพอสำหรับ 3 รอบต่อแถว --}}
            @foreach ($slots as $slot)
                <x-ui.time-slot wire:key="{{ $key }}-{{ $slot['trip']->id }}" :time="$slot['trip']->departs_at->format('H:i')"
                                :state="$slot['state']" :note="$slot['note']" wire:click="{{ $action }}({{ $slot['trip']->id }})" />
            @endforeach
        </div>
    @endif
    {{-- ข้อความเดียวกับกล่องที่แสดงอยู่เหนือรายการแล้ว ($shownAbove) ไม่ต้องซ้ำ --}}
    @error($field)
        @if ($message !== ($shownAbove ?? null))<x-ui.alert class="mt-3" data-field-error>{{ $message }}</x-ui.alert>@endif
    @enderror
</section>
