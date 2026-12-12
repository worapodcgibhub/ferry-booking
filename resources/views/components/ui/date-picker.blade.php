@props([
    'model',                 // ชื่อ property ของ Livewire ที่เก็บวันที่ (ISO ค.ศ. Y-m-d) เช่น departDate
    'value' => null,         // ค่าปัจจุบัน (ใช้แสดงข้อความตั้งต้นจากเซิร์ฟเวอร์ ก่อน Alpine ทำงาน)
    'id' => null,
    'min' => null,           // วันแรกที่เลือกได้ (ISO) ไม่ใส่ = วันนี้
    'max' => null,           // วันสุดท้ายที่เลือกได้ (ISO) ไม่ใส่ = ไม่จำกัด
    'startModel' => null,    // ช่องวันกลับ: property ของวันไป (วันก่อนวันไปเลือกไม่ได้ ปฏิทินเปิดที่เดือนของวันไป และแสดงช่วงไป–กลับ)
    'endModel' => null,      // ช่องวันไป (ไป-กลับ): property ของวันกลับ ไว้แสดงช่วงไป–กลับ
    'label' => 'เลือกวันที่',
])
@php
    $id = $id ?? 'dp-'.str_replace('.', '-', $model);
    $min = $min ?? now()->toDateString();
    $iso = is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
@endphp
{{--
    ช่องวันที่ของเราเอง (Alpine + Blade ไม่มีไลบรารี): ปุ่มแสดงวันที่ตัวเลข วัน/เดือน/ปี ค.ศ. เติมศูนย์ เช่น "18/12/2026" กดแล้วเปิดปฏิทินรายเดือน
    (desktop = popover, มือถือ = bottom sheet ผ่าน x-ui.popover-sheet) ค่าที่เขียนกลับ Livewire เป็น ISO ค.ศ. Y-m-d เหมือน <input type=date> เดิม
    คีย์บอร์ด: ลูกศร เลื่อนวัน, PageUp/PageDown เปลี่ยนเดือน, Enter/Space เลือก, Esc ปิด
--}}
<div class="relative" data-date-picker="{{ $model }}"
     x-data="{
        open: false, vy: 0, vm: 0, focus: null,
        model: @js($model), startModel: @js($startModel), endModel: @js($endModel),
        min: @js($min), max: @js($max), today: @js(now()->toDateString()),
        days: @js(thai_weekdays()),
        valid(v) { return typeof v === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(v) ? v : null },
        get value() { return this.valid(this.$wire.$get(this.model)) },
        get start() { return this.startModel ? this.valid(this.$wire.$get(this.startModel)) : null },
        get end() { return this.endModel ? this.valid(this.$wire.$get(this.endModel)) : null },
        get lo() { return (this.start && this.start > this.min) ? this.start : this.min },
        get rs() { return this.startModel ? this.start : this.value },
        get re() { return this.startModel ? this.value : this.end },
        pad(n) { return String(n).padStart(2, '0') },
        iso(y, m, d) { return y + '-' + this.pad(m + 1) + '-' + this.pad(d) },
        dow(v) { return new Date(Date.UTC(+v.slice(0, 4), +v.slice(5, 7) - 1, +v.slice(8, 10))).getUTCDay() },
        text(v) { return v.slice(8, 10) + '/' + v.slice(5, 7) + '/' + v.slice(0, 4) },
        long(v) { return this.days[this.dow(v)] + ' ' + this.text(v) },
        off(v) { return v < this.lo || (!!this.max && v > this.max) },
        inView(v) { return +v.slice(0, 4) === this.vy && +v.slice(5, 7) - 1 === this.vm },
        get cells() {
            const first = new Date(Date.UTC(this.vy, this.vm, 1)).getUTCDay();
            const n = new Date(Date.UTC(this.vy, this.vm + 1, 0)).getUTCDate();
            const out = [];
            for (let i = 0; i < first; i++) out.push(null);
            for (let d = 1; d <= n; d++) out.push(this.iso(this.vy, this.vm, d));
            return out;
        },
        get canPrev() { const l = this.lo; return this.vy * 12 + this.vm > +l.slice(0, 4) * 12 + +l.slice(5, 7) - 1 },
        get canNext() { return !this.max || this.vy * 12 + this.vm < +this.max.slice(0, 4) * 12 + +this.max.slice(5, 7) - 1 },
        firstOk() { return this.cells.find(c => c && !this.off(c)) || null },
        show() {
            if (this.open) { this.open = false; return }
            const b = (this.startModel ? this.start : null) || this.value || this.lo;
            this.vy = +b.slice(0, 4); this.vm = +b.slice(5, 7) - 1;
            this.focus = (this.value && this.inView(this.value) && !this.off(this.value)) ? this.value : this.firstOk();
            this.open = true;
            this.$nextTick(() => this.focusDay());
        },
        focusDay() {
            if (!this.focus) this.focus = this.firstOk();
            const el = this.focus && this.$refs.grid.querySelector('[data-iso=&quot;' + this.focus + '&quot;]');
            if (el) el.focus();
        },
        shift(n) {
            const d = new Date(Date.UTC(this.vy, this.vm + n, 1));
            this.vy = d.getUTCFullYear(); this.vm = d.getUTCMonth();
            this.focus = this.firstOk();
        },
        pick(v) {
            if (this.off(v)) return;
            this.$wire.$set(this.model, v);
            this.open = false;
            this.$nextTick(() => this.$refs.trigger.focus());
        },
        move(e) {
            const days = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
            const months = { PageUp: -1, PageDown: 1 }[e.key];
            if (days === undefined && months === undefined) return;
            e.preventDefault();
            const cur = this.focus || this.value || this.lo;
            let y = +cur.slice(0, 4), m = +cur.slice(5, 7) - 1, d = +cur.slice(8, 10);
            let t;
            if (days !== undefined) {
                const x = new Date(Date.UTC(y, m, d + days));
                t = this.iso(x.getUTCFullYear(), x.getUTCMonth(), x.getUTCDate());
            } else {
                const last = new Date(Date.UTC(y, m + months + 1, 0)).getUTCDate();
                const x = new Date(Date.UTC(y, m + months, Math.min(d, last)));
                t = this.iso(x.getUTCFullYear(), x.getUTCMonth(), x.getUTCDate());
            }
            if (this.off(t)) return;
            this.focus = t; this.vy = +t.slice(0, 4); this.vm = +t.slice(5, 7) - 1;
            this.$nextTick(() => this.focusDay());
        },
        dayClass(c) {
            if (this.off(c)) return 'cursor-not-allowed text-slate-300';
            if (c === this.value) return 'bg-primary font-bold text-white';
            if (c === this.rs || c === this.re) return 'bg-primary/25 font-bold text-primary';
            if (this.rs && this.re && c > this.rs && c < this.re) return 'bg-primary-50 text-navy';
            return 'text-navy hover:bg-sea-50';
        },
     }"
     @click.outside="open = false">
    <button type="button" id="{{ $id }}" x-ref="trigger" @click="show()" data-iso="{{ $iso }}"
            aria-haspopup="dialog" :aria-expanded="open ? 'true' : 'false'"
            class="field flex min-h-12 items-center gap-2 text-left tabular-nums">
        <svg class="size-5 shrink-0 text-primary" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path stroke-linecap="round" d="M3.5 10h17M8 3v4M16 3v4"/></svg>
        <span data-date-text x-text="value ? text(value) : @js($label)" class="truncate">{{ $iso ? date_numeric($iso) : $label }}</span>
    </button>

    <x-ui.popover-sheet :label="$label">
        <div class="mb-2 flex items-center justify-between gap-2">
            <button type="button" @click="shift(-1)" :disabled="!canPrev" aria-label="เดือนก่อนหน้า"
                    class="inline-flex size-11 items-center justify-center rounded-full text-navy hover:bg-sea-50 disabled:cursor-not-allowed disabled:text-slate-300 disabled:hover:bg-transparent md:size-9">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>
            </button>
            <div class="font-extrabold text-navy" aria-live="polite" data-month-title x-text="pad(vm + 1) + '/' + vy"></div>
            <button type="button" @click="shift(1)" :disabled="!canNext" aria-label="เดือนถัดไป"
                    class="inline-flex size-11 items-center justify-center rounded-full text-navy hover:bg-sea-50 disabled:cursor-not-allowed disabled:text-slate-300 disabled:hover:bg-transparent md:size-9">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
            </button>
        </div>
        <div class="grid grid-cols-7 text-center text-warning font-bold text-slate-500" aria-hidden="true">
            @foreach (['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'] as $w)<span class="py-1">{{ $w }}</span>@endforeach
        </div>
        <div x-ref="grid" role="grid" class="grid grid-cols-7 gap-y-1 text-center" @keydown="move($event)">
            <template x-for="(c, i) in cells" :key="vy + '-' + vm + '-' + i">
                <div class="flex justify-center">
                    <button type="button" x-show="c" :data-iso="c" :disabled="c && off(c)" :tabindex="c && focus === c ? 0 : -1"
                            :aria-label="c ? long(c) : null" :aria-pressed="c && c === value ? 'true' : 'false'" :aria-current="c === today ? 'date' : null"
                            @click="pick(c)" @focus="focus = c"
                            class="size-11 rounded-full text-body tabular-nums md:size-9 md:text-sm"
                            :class="c ? dayClass(c) : ''"
                            x-text="c ? +c.slice(8, 10) : ''"></button>
                </div>
            </template>
        </div>
    </x-ui.popover-sheet>
</div>
