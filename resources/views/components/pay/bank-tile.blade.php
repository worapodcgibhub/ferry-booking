@props([
    'method',               // เช่น mobile_banking_scb (ต้องอยู่ใน Methods::ALL)
    'label',                // ชื่อเต็มจาก Methods (ใช้เป็นชื่อปุ่มสำหรับโปรแกรมอ่านหน้าจอ)
    'current' => false,     // ธนาคารนี้กำลังรออนุมัติอยู่
])

@php
    // แสดงผลอย่างเดียว (รายการช่องทางจริงอยู่ที่ Methods): ชื่อสั้นสำหรับช่องแคบ, ชื่อไฟล์โลโก้, สีแบรนด์
    // โลโก้ชุด Omise banks-logo เป็นลายเส้นสีขาว ต้องวางบนสี่เหลี่ยมสีแบรนด์ (สีจาก banks.json ของชุดเดียวกัน)
    // ระยะขอบในพื้นสี่เหลี่ยม 40px (ขอบรอบด้านเท่ากัน) ให้ลายเส้นกินพื้นที่ ≈ 60-65% วัดจากกรอบลายเส้นจริงของแต่ละไฟล์ (viewBox 128):
    //   kbank/krungsri/ktb ลายเส้นเต็ม 100% ของกรอบ → p-1.75 (7px → 26px = 65%)
    //   scb เต็ม ≈ 89% → p-1.5 (6px → ช่อง 28px × 0.89 ≈ 25px = 62.5%)
    //   bbl สูงเต็ม 100% แต่กว้างแค่ ≈ 73% (ทรงสูง) → p-1.5 (ช่อง 28px: สูง 70% กว้าง 51%) เพื่อให้พื้นที่ที่เห็นใกล้เคียงตัวอื่น
    $banks = [
        'mobile_banking_scb' => ['ไทยพาณิชย์', 'SCB Easy', 'scb', '#4e2e7f', 'p-1.5'],
        'mobile_banking_kbank' => ['กสิกรไทย', 'K PLUS', 'kbank', '#138f2d', 'p-1.75'],
        'mobile_banking_bay' => ['กรุงศรี', 'KMA', 'krungsri', '#fec43b', 'p-1.75'],
        'mobile_banking_bbl' => ['กรุงเทพ', 'Bualuang mBanking', 'bbl', '#1e4598', 'p-1.5'],
        'mobile_banking_ktb' => ['กรุงไทย', 'Krungthai NEXT', 'ktb', '#1ba5e1', 'p-1.75'],
    ];
    [$name, $app, $file, $color, $pad] = $banks[$method] ?? [$label, null, null, null, 'p-1.75'];
    // โลโก้: public/images/pay/{scb|kbank|krungsri|bbl|ktb}.svg (หรือ .png) มีไฟล์ = แสดงภาพ ไม่มี = แสดงชื่ออย่างเดียว
    $logo = $file ? collect(['svg', 'png'])->map(fn ($ext) => "images/pay/{$file}.{$ext}")->first(fn ($path) => is_file(public_path($path))) : null;
@endphp

<button type="button" data-method="{{ $method }}" aria-label="{{ $label }}" @if ($current) aria-current="true" @endif
    {{ $attributes->class([
        'flex min-h-24 min-w-0 flex-col items-center justify-center gap-1 rounded-control bg-white p-2 text-center transition',
        'hover:border-primary hover:bg-primary-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
        'disabled:cursor-not-allowed disabled:opacity-50',
        'border-2 border-primary bg-primary-50' => $current,
        'border border-slate-200' => ! $current,
    ]) }}>
    @if ($logo)
        <span class="inline-flex size-10 shrink-0 overflow-hidden rounded-lg {{ $pad }}" style="background-color: {{ $color ?? '#64748b' }}" aria-hidden="true">
            <img src="{{ asset($logo) }}" alt="" width="40" height="40" class="size-full object-contain" data-bank-logo>
        </span>
    @endif
    <span class="w-full break-words text-sm font-bold leading-tight text-navy">{{ $name }}</span>
    @if ($app)<span class="w-full break-words text-xs leading-tight text-slate-500">{{ $app }}</span>@endif
    @if ($current)<span class="text-xs font-semibold text-primary">เลือกอยู่</span>@endif
</button>
