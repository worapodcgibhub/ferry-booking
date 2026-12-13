{{--
    หน้าสรุป (คอลัมน์ขวา ขั้น 3): ตัวนับเวลา/หมดเวลา + ราคาจาก PriceCalculator และยอดรวม (data-total ตัวเดียวในหน้า)
    อยู่ใน data-wizard-aside ของ wizard ร่วมกับปุ่มชำระเงิน · มือถือ: order-2 / order-6 ให้อยู่ตำแหน่งเดิมในรายการสรุป
--}}
    @if ($expired)
        <div class="order-2 space-y-3 split:order-none" data-expired>
            <x-ui.alert variant="warning" title="หมดเวลากดชำระเงิน">
                ที่นั่งยังไม่ได้ถูกกันไว้ กด "ต่อเวลา" เพื่อตรวจที่นั่งและราคาล่าสุดอีกครั้ง แล้วจึงชำระเงินได้
            </x-ui.alert>
            <x-ui.button type="button" variant="outline" class="w-full" wire:click="extend" wire:loading.attr="disabled" wire:target="extend">
                ต่อเวลา
            </x-ui.button>
        </div>
    @else
        <x-ui.countdown :seconds="$secondsLeft" label="กดชำระเงินภายใน" wire:key="countdown-{{ $summaryStartedAt }}" class="order-2 split:order-none" />
    @endif

    @if ($quote)
        <section aria-labelledby="sum-price" class="order-6 split:order-none">
            <h2 id="sum-price" class="mb-2 font-semibold">ราคา <span class="font-normal text-slate-500">(ต่อคนต่อเที่ยว)</span></h2>
            {{-- overflow-hidden: แถวยอดรวมพื้นเทาไม่ล้นขอบมนของการ์ด --}}
            <div class="divide-y divide-slate-100 overflow-hidden rounded-card border border-slate-200" data-price-card>
                @foreach ($quote->legs as $direction => $leg)
                    @php
                        // เด็กเล็กที่ลูกค้าติ๊กซื้อที่นั่ง แยกบรรทัดจากเด็กตามอายุ ใช้ plan เดียวกับที่คิดเงิน
                        $bought = $quote->plan ? $quote->plan->count(\App\Support\PassengerPlan::BOUGHT) : 0;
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
