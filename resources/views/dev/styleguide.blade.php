{{-- Style guide ของธีม CI + คอมโพเนนต์กลาง เปิดได้เฉพาะ APP_ENV=local (ดู routes/web.php) --}}
@php
    $swatches = [
        ['primary', 'น้ำเงินหลัก ปุ่ม ลิงก์', 'bg-primary', '#0558C8'],
        ['slot', 'ปุ่มเวลาที่เลือก', 'bg-slot', '#0474CC'],
        ['orange', 'ชำระเงิน นับถอยหลัง', 'bg-orange', '#F4720C'],
        ['green', 'ขั้น 2-4 สำเร็จ', 'bg-green', '#0C9474'],
        ['purple', 'ขั้น 6', 'bg-purple', '#6B3FC8'],
        ['danger', 'คำเตือน ยอดรวม', 'bg-danger', '#D92D20'],
        ['navy', 'ตัวอักษร', 'bg-navy', '#14193A'],
    ];
    $steps = [1 => 'ค้นหาเที่ยวเรือ', 2 => 'เลือกรอบขาไป', 3 => 'เลือกรอบขากลับ', 4 => 'ข้อมูลผู้โดยสาร', 5 => 'ชำระเงิน', 6 => 'ยืนยันการจอง'];
@endphp

<x-layouts.mobile title="Style guide — เรือไปเกาะ">
    <x-slot:header>
        <x-ui.step-header :step="2" title="เลือกรอบเรือขาไป" back-href="{{ route('home') }}" />
    </x-slot:header>

    <div class="space-y-8 px-4 pb-8">
        <p class="rounded-control bg-slate-100 p-3 text-warning text-slate-600">
            หน้านี้เปิดได้เฉพาะเครื่อง local แก้สีและขนาดได้ที่ <code>@theme</code> ใน <code>resources/css/app.css</code>
        </p>

        <section aria-labelledby="sg-color">
            <h2 id="sg-color" class="text-title">สี</h2>
            <ul class="mt-3 grid grid-cols-2 gap-3">
                @foreach ($swatches as [$name, $use, $class, $hex])
                    <li class="flex items-center gap-3">
                        <span class="{{ $class }} size-11 shrink-0 rounded-control"></span>
                        <span class="min-w-0 text-sm leading-tight"><b class="block">{{ $name }}</b>{{ $hex }}<span class="block text-slate-500">{{ $use }}</span></span>
                    </li>
                @endforeach
            </ul>
        </section>

        <section aria-labelledby="sg-type">
            <h2 id="sg-type" class="text-title">ตัวอักษร Prompt</h2>
            <div class="mt-3 space-y-2">
                <p class="text-title">หัวข้อหน้า 20px ตัวหนา</p>
                <p class="text-button">ปุ่ม 17px ตัวหนา</p>
                <p class="text-body">เนื้อหา 16px ตราด → เกาะกูด 12/12/2026 ผู้ใหญ่ 2 คน</p>
                <p class="text-warning text-danger">คำเตือน 14px กรุณาชำระเงินภายในเวลาที่กำหนด</p>
            </div>
        </section>

        <section aria-labelledby="sg-steps">
            <h2 id="sg-steps" class="text-title">ส่วนหัวขั้นตอน</h2>
            <div class="-mx-4 mt-1 divide-y divide-slate-100">
                @foreach ($steps as $n => $title)
                    <x-ui.step-header :step="$n" :title="$title" />
                @endforeach
            </div>
        </section>

        <section aria-labelledby="sg-buttons" class="space-y-3">
            <h2 id="sg-buttons" class="text-title">ปุ่ม</h2>
            <x-ui.button block>ค้นหาเที่ยวเรือ</x-ui.button>
            <x-ui.button variant="orange" block>ชำระเงิน 1,000 บาท</x-ui.button>
            <x-ui.button variant="outline" block>แก้ไขการค้นหา</x-ui.button>
            <x-ui.button block disabled>ยังเลือกไม่ได้</x-ui.button>
        </section>

        <section aria-labelledby="sg-slots">
            <h2 id="sg-slots" class="text-title">ปุ่มเวลา</h2>
            <div class="mt-3 grid grid-cols-3 gap-2">
                <x-ui.time-slot time="09:00" note="เหลือ 24 ที่" />
                <x-ui.time-slot time="10:30" state="selected" note="เหลือ 8 ที่" />
                <x-ui.time-slot time="14:00" state="full" />
            </div>
        </section>

        <section aria-labelledby="sg-stepper">
            <h2 id="sg-stepper" class="text-title">ตัวนับจำนวน</h2>
            <div class="mt-2 divide-y divide-slate-100">
                <x-ui.stepper label="ผู้ใหญ่" hint="อายุ 12 ปีขึ้นไป" :value="2" :min="1" :max="9" />
                <x-ui.stepper label="เด็ก" hint="อายุ 3-11 ปี" :value="0" :min="0" :max="9" />
            </div>
        </section>

        <section aria-labelledby="sg-radio">
            <h2 id="sg-radio" class="text-title">ตัวเลือกแบบการ์ด</h2>
            <fieldset class="mt-3 space-y-2">
                <legend class="sr-only">ประเภทการเดินทาง</legend>
                <x-ui.radio-card name="sg-trip" value="return" title="ไป-กลับ" description="เลือกรอบขาไปและขากลับ" checked />
                <x-ui.radio-card name="sg-trip" value="oneway" title="เที่ยวเดียว" description="ไปอย่างเดียว">
                    <span class="font-bold text-danger">450</span> <span class="text-sm">บาท</span>
                </x-ui.radio-card>
                <x-ui.radio-card name="sg-trip" value="closed" title="เหมาลำ" description="ยังไม่เปิดให้จอง" disabled />
            </fieldset>
        </section>

        <section aria-labelledby="sg-input" class="space-y-4">
            <h2 id="sg-input" class="text-title">ช่องกรอก</h2>
            <x-ui.input label="ชื่อผู้จอง" name="sg_name" hint="ตามบัตรประชาชนหรือพาสปอร์ต" required autocomplete="name" />
            <x-ui.input label="อีเมล" name="sg_email" type="email" value="somchai@" error="รูปแบบอีเมลไม่ถูกต้อง" />
        </section>

        <section aria-labelledby="sg-select" class="space-y-4">
            <h2 id="sg-select" class="text-title">ช่องเลือกและวันที่</h2>
            <x-ui.select label="ท่าเรือต้นทาง" name="sg_port" :options="[1 => 'ท่าเรือตราด', 2 => 'ท่าเรือแหลมงอบ']" :selected="1" />
            <x-ui.date-field label="วันเดินทาง" name="sg_date" value="2023-07-20" hint="แสดงเป็น dd/mm/yyyy ส่วนค่าที่ส่งเป็น ISO" />
            <x-ui.date-field label="วันกลับ" name="sg_date_bad" error="วันกลับต้องไม่ก่อนวันไป" />
            <div class="-mx-4 border-t border-slate-100">
                <x-ui.step-header :step="2" :total="5" tone="green" :tones="['blue', 'green', 'green', 'orange', 'purple']" title="เที่ยวเดียว: เลขเลื่อน สีตามหน้าจอ" />
            </div>
        </section>

        <section aria-labelledby="sg-alert" class="space-y-3">
            <h2 id="sg-alert" class="text-title">กล่องเตือนและนับถอยหลัง</h2>
            <x-ui.alert title="ตรวจชื่อก่อนชำระเงิน">ชื่อผู้โดยสารต้องตรงกับบัตรที่ใช้แสดงตอนขึ้นเรือ</x-ui.alert>
            <p class="text-sm text-slate-500">variant: danger (ค่าเริ่มต้น) · warning · info</p>
            <x-ui.alert variant="warning" title="ราคาเปลี่ยน">กรุณาตรวจสอบยอดใหม่ก่อนกดชำระเงิน</x-ui.alert>
            <x-ui.alert variant="info">ที่นั่งจะถูกกันไว้เมื่อกดชำระเงิน และต้องชำระภายใน 60 นาที</x-ui.alert>
            <x-ui.countdown time="14:59" note="หากเกินเวลา ระบบจะคืนที่นั่งให้ผู้อื่น" />
        </section>

        <section aria-labelledby="sg-nav">
            <h2 id="sg-nav" class="text-title">แถบเมนูล่าง</h2>
            <p class="mt-1 text-sm text-slate-500">แสดงอยู่ที่ขอบล่างของหน้านี้</p>
        </section>
    </div>

    <x-slot:bottomNav>
        <x-ui.bottom-nav active="search" />
    </x-slot:bottomNav>
</x-layouts.mobile>
