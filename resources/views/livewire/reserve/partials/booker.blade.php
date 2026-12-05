{{-- ขั้นข้อมูลผู้จอง: 6 หน้าย่อย ค่าทั้งหมดอยู่ใน state ของ Wizard (ย้อนกลับแล้วไม่หาย) ตรวจฝั่งเซิร์ฟเวอร์ตอนกดถัดไป --}}
<div data-booker-page="{{ $sub }}" class="space-y-6">
    @if ($sub === 1)
        <header>
            <h2 class="text-title">ผู้จองและเบอร์ติดต่อ</h2>
            <p class="text-slate-600">ทีมงานจะโทรหาเบอร์นี้เมื่อมีเรื่องเกี่ยวกับการเดินทาง</p>
        </header>
        <x-ui.input label="ชื่อผู้จอง" name="contactName" wire:model="contactName" autocomplete="name" required />
        <x-ui.input label="เบอร์โทรหลัก" name="contactPhone" type="tel" wire:model="contactPhone"
                    inputmode="tel" autocomplete="tel" placeholder="08X-XXX-XXXX" required />
        <x-ui.input label="เบอร์ฉุกเฉิน" name="emergencyPhone" type="tel" wire:model="emergencyPhone"
                    inputmode="tel" autocomplete="off" placeholder="08X-XXX-XXXX" required
                    hint="เบอร์ของญาติหรือเพื่อนร่วมทาง ใช้เมื่อโทรหาท่านไม่ติด" />
    @endif

    @if ($sub === 2)
        <header>
            <h2 class="text-title">อีเมลและการเดินทางมาท่าเรือ</h2>
        </header>
        <div class="space-y-2">
            <x-ui.input label="อีเมล" name="contactEmail" type="email" wire:model="contactEmail"
                        inputmode="email" autocomplete="email" placeholder="name@example.com" required />
            <x-ui.alert>กรุณาใส่อีเมลที่ใช้งานได้จริง ระบบจะส่งการยืนยันการจองไปที่อีเมลนี้</x-ui.alert>
        </div>
        <fieldset>
            <legend class="mb-1.5 font-semibold">มาท่าเรือโดย<span class="text-danger" aria-hidden="true"> *</span></legend>
            <div class="space-y-2">
                @php
                    $arrivalIcons = [
                        'car' => 'M5 17h14M5 17a2 2 0 11-4 0 2 2 0 014 0zm14 0a2 2 0 104 0 2 2 0 00-4 0zM3 17v-4l2-5h12l3 5h1v4',
                        'plane' => 'M10.5 21l1.5-6-7-3V9.5l7 1.5V5a1.5 1.5 0 013 0v6l7-1.5V12l-7 3 1.5 6-3-1.5-3 1.5z',
                        'tour_bus' => 'M5 18V6a2 2 0 012-2h10a2 2 0 012 2v12M5 18h14M5 18v2m14-2v2M5 11h14M8 15h.01M16 15h.01',
                    ];
                @endphp
                @foreach ($arrivalLabels as $value => $label)
                    <x-ui.radio-card wire:key="arrival-{{ $value }}" name="arrivalBy" value="{{ $value }}" :title="$label"
                                     :checked="$arrivalBy === $value" wire:model="arrivalBy">
                        <svg class="size-6 text-slot" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $arrivalIcons[$value] }}"/></svg>
                    </x-ui.radio-card>
                @endforeach
            </div>
            @error('arrivalBy')<x-ui.alert class="mt-2" wire:dirty.remove wire:target="arrivalBy">{{ $message }}</x-ui.alert>@enderror
        </fieldset>
    @endif

    @if ($sub === 3)
        <header>
            <h2 class="text-title">จำนวนผู้โดยสาร</h2>
            <p class="text-slate-600">นับทุกคนที่เดินทาง รวมเด็กเล็ก (ทุกคนใช้ที่นั่ง) สูงสุด {{ $maxPax }} คนต่อการจอง</p>
        </header>
        <div class="divide-y divide-slate-100 rounded-card border border-slate-200 px-4">
            {{-- wire:key มีค่าสูงสุดอยู่ด้วย: ค่าสูงสุดเปลี่ยนแล้ว Alpine ต้องเริ่มใหม่ (x-data ไม่อ่านค่าใหม่หลัง morph) --}}
            <x-ui.stepper wire:key="pax-total-{{ $maxPax }}" label="ผู้โดยสารรวม" :value="$totalPax" :min="1" :max="$maxPax" wire:model.live="totalPax" />
            <x-ui.stepper wire:key="pax-adults-{{ $maxPax }}" label="ผู้ใหญ่" :hint="'อายุ '.($childMaxAge + 1).' ปีขึ้นไป'" :value="$adults" :min="1" :max="$maxPax" wire:model.live="adults" />
            <x-ui.stepper wire:key="pax-children-{{ $maxPax - $adults }}" label="เด็ก" :hint="'อายุไม่เกิน '.$childMaxAge.' ปี'" :value="$children" :min="0" :max="$maxPax - $adults" wire:model.live="children" />
        </div>

        @if ($children > 0)
            <fieldset class="space-y-3">
                <legend class="mb-1 font-semibold">อายุเด็ก (ปี)</legend>
                <p class="text-sm text-slate-500">กรอกอายุ 0–{{ $childMaxAge }} ปี ถ้าอายุ {{ $childMaxAge + 1 }} ปีขึ้นไปให้นับเป็นผู้ใหญ่</p>
                <div class="grid grid-cols-2 gap-3">
                    @foreach ($childAges as $i => $age)
                        {{-- อายุเกิน: ข้อความบอกสิ่งที่ต้องทำยาวกว่าครึ่งจอ ช่องนั้นจึงขยายเต็มแถว --}}
                        @php($overAge = $errors->has("childAges.$i") && is_numeric($age) && (int) $age > $childMaxAge)
                        <x-ui.input wire:key="child-age-{{ $i }}" label="เด็กคนที่ {{ $i + 1 }}" name="childAges.{{ $i }}" type="text"
                                    :class="$overAge ? 'col-span-2' : null" :phrases="$overAge"
                                    inputmode="numeric" pattern="[0-9]*" maxlength="2" autocomplete="off" placeholder="อายุ" wire:model="childAges.{{ $i }}" />
                    @endforeach
                </div>
            </fieldset>
        @endif
    @endif

    @if ($sub === 4)
        <header>
            <h2 class="text-title">สัตว์เลี้ยง</h2>
            <p class="text-slate-600">มีสัตว์เลี้ยงเดินทางไปด้วยหรือไม่</p>
        </header>
        <fieldset>
            <legend class="sr-only">มีสัตว์เลี้ยงหรือไม่</legend>
            <div class="space-y-2">
                <x-ui.radio-card wire:key="pet-no" name="pet" value="no" title="ไม่มี" :checked="$pet === 'no'" wire:model.live="pet" />
                <x-ui.radio-card wire:key="pet-yes" name="pet" value="yes" title="มี" description="(ชำระเงินเพิ่มหน้าเคาน์เตอร์)"
                                 :checked="$pet === 'yes'" wire:model.live="pet" />
            </div>
            @error('pet')<x-ui.alert class="mt-2">{{ $message }}</x-ui.alert>@enderror
        </fieldset>
        @if ($pet === 'yes')
            <p class="rounded-control bg-orange-50 p-3 text-warning text-navy">ค่าบริการสัตว์เลี้ยงไม่รวมในยอดชำระออนไลน์ ชำระที่เคาน์เตอร์ท่าเรือในวันเดินทาง</p>
        @endif
    @endif

    @if ($sub === 5)
        <header>
            <h2 class="text-title">ที่พักบนเกาะ</h2>
            <p class="text-slate-600">ให้รถไปส่งและไปรับกลับ ไม่บังคับ เว้นว่างได้ถ้ายังไม่ทราบ</p>
        </header>
        <x-ui.input label="ที่พักให้รถไปส่ง" name="dropoffPlace" wire:model="dropoffPlace" placeholder="ชื่อที่พัก" maxlength="190" />
        <x-ui.input label="ที่พักให้ไปรับกลับ" name="pickupPlace" wire:model="pickupPlace" placeholder="ชื่อที่พัก" maxlength="190" />
        <x-ui.alert>กรณีพักที่เดียว ใส่ชื่อที่พักเหมือนกัน</x-ui.alert>
    @endif

    @if ($sub === 6)
        <div class="pt-2 text-center">
            @include('livewire.reserve.partials.booker-illustration')
            <h2 class="mt-6 text-title">กรอกข้อมูลผู้จองครบแล้ว</h2>
            <p class="mx-auto mt-1 max-w-[30ch] text-slate-600">กดตรวจสอบข้อมูล เพื่อดูรายละเอียดทั้งหมดอีกครั้งก่อนจอง</p>
        </div>
    @endif
</div>
