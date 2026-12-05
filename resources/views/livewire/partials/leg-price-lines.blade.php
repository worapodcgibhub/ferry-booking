{{-- รายการราคาของขาเดียวจากค่าที่แช่แข็งไว้ตอนจอง (BookingLeg::priceLines) รับ $leg --}}
@foreach ($leg->priceLines() as $line)
    <span class="block tabular-nums">{{ $line['label'] }} {{ $line['count'] }} × {{ number_format($line['unit']) }} = {{ number_format($line['amount']) }} บาท</span>
@endforeach
