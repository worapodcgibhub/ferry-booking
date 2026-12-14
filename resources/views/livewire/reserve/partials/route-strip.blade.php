{{-- แถบเส้นทางของขาที่กำลังเลือก: ท่าต้นทาง ── เรือ ── ท่าปลายทาง (ให้รู้เสมอว่ากำลังเลือกรอบของขาไหน) --}}
@if ($route)
    <div class="rounded-card bg-sea-50 px-4 py-3">
        <div class="flex items-center gap-3">
            <span class="min-w-0 flex-1 font-semibold leading-tight">{{ port_name($route->origin->name) }}</span>
            <span class="flex w-16 shrink-0 items-center text-slot" aria-hidden="true">
                <span class="h-px flex-1 border-t-2 border-dotted border-slot/50"></span>
                <svg class="mx-1 size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 15l2 4h14l2-4H3zM6 15V9h12v6M12 9V4l5 5"/></svg>
                <span class="h-px flex-1 border-t-2 border-dotted border-slot/50"></span>
            </span>
            <span class="min-w-0 flex-1 text-right font-semibold leading-tight">{{ port_name($route->destination->name) }}</span>
        </div>
        <p class="sr-only">จาก {{ $route->origin->name }} ไป {{ $route->destination->name }}</p>
        <p class="mt-1 text-center text-sm text-slate-600">ใช้เวลาเดินทางประมาณ {{ $route->duration_minutes }} นาที</p>
    </div>
@endif
