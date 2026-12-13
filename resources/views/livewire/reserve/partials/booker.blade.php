{{-- ขั้นข้อมูลผู้จอง: ฟอร์มเดียว ค่าทั้งหมดอยู่ใน state ของ Wizard (ย้อนกลับแล้วไม่หาย) ตรวจฝั่งเซิร์ฟเวอร์ครั้งเดียวตอนกดตรวจสอบข้อมูล --}}
<div data-booker-form class="space-y-7 lg:max-w-2xl">
    <section data-booker-section="1" class="space-y-6">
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
    </section>

    <section data-booker-section="2" class="space-y-6 border-t border-slate-100 pt-6">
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
            @error('arrivalBy')<x-ui.alert class="mt-2" data-field-error wire:dirty.remove wire:target="arrivalBy">{{ $message }}</x-ui.alert>@enderror
        </fieldset>
    </section>

    <section data-booker-section="3" class="space-y-3 border-t border-slate-100 pt-6">
        <header>
            <h2 class="text-title">ผู้โดยสาร</h2>
        </header>
        <div class="flex items-center justify-between gap-3 rounded-card border border-slate-200 px-4 py-3">
            @php($paxText = 'ผู้ใหญ่ '.$adults.($children > 0 ? ' · เด็ก '.$children.' ('.collect($childAges)->map(fn ($x) => (int) $x)->join(', ').' ปี)' : ''))
            <p class="min-w-0 font-semibold" data-booker-passengers>{{ $paxText }}</p>
            <a href="{{ $searchUrl }}" data-edit-passengers x-on:click="if (! confirm('ข้อมูลที่กรอกไว้จะหาย ต้องเลือกรอบและกรอกข้อมูลใหม่ ต้องการกลับไปแก้ที่หน้าแรกหรือไม่?')) $event.preventDefault()"
               class="-mr-2 inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-control px-2 font-semibold text-primary underline underline-offset-2 hover:bg-primary-50 focus-visible:outline-2 focus-visible:outline-primary">แก้ไข</a>
        </div>
        <p class="text-sm text-slate-500">จำนวนผู้โดยสารและอายุเด็กแก้ได้ที่หน้าแรกเท่านั้น (สูงสุด {{ $maxPax }} คนต่อการจอง)</p>
        @if ($errors->has('childAges.*') || $errors->has('adults'))
            <x-ui.alert data-field-error>ข้อมูลผู้โดยสารไม่ถูกต้อง กรุณากลับไปแก้ที่หน้าแรก: {{ $errors->first('childAges.*') ?: $errors->first('adults') }}</x-ui.alert>
        @endif
    </section>

    <section data-booker-section="4" class="space-y-6 border-t border-slate-100 pt-6">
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
            @error('pet')<x-ui.alert class="mt-2" data-field-error>{{ $message }}</x-ui.alert>@enderror
        </fieldset>
        @if ($pet === 'yes')
            <p class="rounded-control bg-orange-50 p-3 text-warning text-navy">ค่าบริการสัตว์เลี้ยงไม่รวมในยอดชำระออนไลน์ ชำระที่เคาน์เตอร์ท่าเรือในวันเดินทาง</p>
        @endif
    </section>

    <section data-booker-section="5" class="space-y-6 border-t border-slate-100 pt-6">
        <header>
            <h2 class="text-title">ที่พักบนเกาะ</h2>
            <p class="text-slate-600">ให้รถไปส่งและไปรับกลับ ไม่บังคับ เว้นว่างได้ถ้ายังไม่ทราบ</p>
        </header>
        <x-ui.input label="ที่พักให้รถไปส่ง" name="dropoffPlace" wire:model="dropoffPlace" placeholder="ชื่อที่พัก" maxlength="190" />
        <x-ui.input label="ที่พักให้ไปรับกลับ" name="pickupPlace" wire:model="pickupPlace" placeholder="ชื่อที่พัก" maxlength="190" />
        <p class="text-sm text-slate-600" data-places-hint>กรณีพักที่เดียว ใส่ชื่อที่พักเหมือนกัน (ไม่บังคับ เว้นว่างได้)</p>
    </section>
</div>
