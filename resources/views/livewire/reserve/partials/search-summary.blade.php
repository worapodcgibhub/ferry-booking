{{-- แถบสรุปค่าค้นหาจากหน้าแรก (เส้นทาง วัน ผู้โดยสาร) + "แก้ไข" กลับหน้าแรกพร้อมค่าเดิมครบ ($editSearch = false: ไม่มีปุ่มแก้ไข ใช้ในคอลัมน์ขวาของขั้น 2) --}}
@if ($outRoute)
    <div class="flex items-start gap-3 rounded-card border border-slate-200 bg-white px-4 py-3" data-search-summary>
        <dl class="min-w-0 flex-1 space-y-1 text-sm text-slate-600">
            <dt class="sr-only">เส้นทาง</dt>
            <dd class="font-semibold text-navy">{{ port_name($outRoute->origin->name) }} → {{ port_name($outRoute->destination->name) }} · <span class="whitespace-nowrap">{{ $tripType === 'round' ? 'ไป-กลับ' : 'เที่ยวเดียว' }}</span></dd>
            <dt class="sr-only">วันเดินทาง</dt>
            <dd data-summary-dates>{{ $outDateLabel }}@if ($tripType === 'round') – {{ $retDateLabel }}@endif</dd>
            <dt class="sr-only">ผู้โดยสาร</dt>
            <dd data-summary-pax>ผู้ใหญ่ {{ $adults }} คน@if ($children > 0) · เด็ก {{ $children }} คน @endif</dd>
        </dl>
        @if ($editSearch ?? true)<a href="{{ $searchUrl }}" class="-mr-2 inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-control px-2 font-semibold text-primary underline underline-offset-2 hover:bg-primary-50 focus-visible:outline-2 focus-visible:outline-primary" data-edit-search>แก้ไข</a>@endif
    </div>
@endif
