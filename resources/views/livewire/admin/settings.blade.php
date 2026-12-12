<div>
    <h1 class="mb-4 text-2xl font-extrabold">ตั้งค่า</h1>
    @if ($flash)<div class="mb-3 rounded-control bg-green-50 p-3 font-semibold text-green-800" role="status">{{ $flash }}</div>@endif

    <div class="grid gap-4 lg:grid-cols-2">
        <form wire:submit="save" class="card grid content-start gap-3 p-4">
            <h2 class="font-extrabold">ราคาเด็ก</h2>
            <div>
                <label class="label" for="charge-start-age">อายุเริ่มเก็บเงิน (ปี)</label>
                <input id="charge-start-age" type="text" inputmode="numeric" wire:model="chargeStartAge" class="field max-w-[8rem]" data-charge-start-age>
                @error('chargeStartAge')<p class="err">{{ $message }}</p>@enderror
                <p class="mt-1 text-xs text-slate-500">
                    เด็กอายุต่ำกว่านี้ไม่เสียค่าโดยสาร นั่งกับผู้ปกครอง (ผู้ใหญ่ 1 คนต่อเด็ก 1 คน) หรือซื้อที่นั่งราคาเด็กได้
                    กรอก 0–{{ $max }} ปี · 0 = ไม่มีเด็กฟรี · {{ $max }} = เด็กทุกคนฟรี ไม่มีช่วงราคาเด็ก
                </p>
            </div>
            <p class="text-xs text-slate-500">การเปลี่ยนค่ามีผลกับการจองใหม่เท่านั้น การจองเดิมไม่เปลี่ยนยอดเงินและที่นั่ง</p>
            <div><button class="btn-primary" wire:loading.attr="disabled" wire:target="save">บันทึก</button></div>
        </form>

        <div class="card p-4" data-age-bands>
            <h2 class="mb-2 font-extrabold">ที่ใช้อยู่ตอนนี้ (อายุเริ่มเก็บเงิน {{ $current }} ปี)</h2>
            <dl class="divide-y divide-slate-100 text-sm">
                @foreach ($bands as [$label, $range])
                    <div class="flex justify-between gap-3 py-2">
                        <dt class="text-slate-500">{{ $label }}</dt>
                        <dd class="font-semibold {{ $range === null ? 'text-slate-400' : '' }}">{{ $range ?? 'ไม่มี' }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-2 text-xs text-slate-500">ราคาเด็กต่อเส้นทางตั้งที่หน้าเส้นทาง · อายุเด็กสูงสุด {{ (int) config('ferry.child_max_age') }} ปี ตั้งในไฟล์ตั้งค่าของเซิร์ฟเวอร์</p>
        </div>
    </div>
</div>
