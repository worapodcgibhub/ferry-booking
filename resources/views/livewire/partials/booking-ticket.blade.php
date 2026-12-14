{{-- ตั๋วเรือของการจอง: หัวตั๋วกรมท่า (เลขจอง + สถานะ) รอยปรุ แล้วเที่ยวเรือแต่ละขา รับ $booking --}}
@php
    $statusTone = ['pending' => 'bg-orange-50 text-navy', 'confirmed' => 'bg-green text-white', 'cancelled' => 'bg-slate-200 text-navy', 'expired' => 'bg-slate-200 text-navy'];
    $paymentTone = ['unpaid' => 'bg-white/15 text-white', 'submitted' => 'bg-primary-50 text-navy', 'verified' => 'bg-green text-white', 'rejected' => 'bg-danger text-white'];
@endphp
<section aria-label="ตั๋วการจอง" class="overflow-hidden rounded-card border border-slate-200 bg-white">
    <div class="bg-navy px-4 py-4 text-white">
        <p class="text-sm text-white/75">เลขจอง {{ $booking->trip_type === 'round' ? 'เที่ยวไป–กลับ' : 'เที่ยวเดียว' }}</p>
        <p class="text-3xl font-bold tracking-wide break-all tabular-nums">{{ $booking->reference }}</p>
        <div class="mt-3 flex flex-wrap gap-2">
            <span class="badge py-1 {{ $statusTone[$booking->booking_status] }}">สถานะการจอง: {{ $booking->booking_status_label }}</span>
            <span class="badge py-1 {{ $paymentTone[$booking->payment_status] }}">การชำระเงิน: {{ $booking->payment_status_label }}</span>
        </div>
    </div>

    @foreach ($booking->legs as $leg)
        @php($route = $leg->trip->route)
        <div class="border-b border-dashed border-slate-300 px-4 py-4">
            <div class="flex items-baseline justify-between gap-3">
                <h2 class="font-bold text-primary">{{ $leg->direction === 'return' ? 'ขากลับ' : 'ขาไป' }}</h2>
                <p class="font-semibold">{{ date_numeric($leg->trip->departs_at) }}</p>
            </div>
            <div class="mt-2 grid grid-cols-[1fr_auto_1fr] items-start gap-3">
                <div>
                    <p class="text-2xl font-bold tabular-nums">{{ $leg->trip->departs_at->format('H:i') }}</p>
                    <p class="text-sm leading-snug">{{ port_name($route->origin->name) }}</p>
                </div>
                <svg class="mt-3 h-3 w-12 text-primary" viewBox="0 0 48 12" fill="none" stroke="currentColor" stroke-width="2" aria-label="ไปยัง" role="img"><circle cx="4" cy="6" r="3"/><path stroke-dasharray="3 4" d="M10 6h28"/><circle cx="44" cy="6" r="3" fill="currentColor"/></svg>
                <div class="text-right">
                    <p class="text-2xl font-bold tabular-nums">{{ $leg->trip->arrives_at->format('H:i') }}</p>
                    <p class="text-sm leading-snug">{{ port_name($route->destination->name) }}</p>
                </div>
            </div>
            @if ($route->origin->boarding_point)<p class="mt-2 text-sm text-slate-600">จุดขึ้นเรือ: {{ $route->origin->boarding_point }}</p>@endif
            <div class="mt-3 text-sm text-slate-600">
                @include('livewire.partials.leg-price-lines', ['leg' => $leg])
                <p class="mt-0.5 flex justify-between font-semibold text-navy"><span>รวมขานี้</span><span class="tabular-nums">{{ number_format($leg->amount) }} บาท</span></p>
            </div>
        </div>
    @endforeach

    <div class="flex items-center justify-between gap-3 bg-primary-50 px-4 py-3">
        <p class="font-semibold">ยอดรวม<span class="block text-sm font-normal text-slate-600">{{ $booking->passengerSummary() }}</span></p>
        <p class="text-2xl font-bold whitespace-nowrap text-primary tabular-nums">{{ number_format($booking->total_amount) }} บาท</p>
    </div>
</section>
