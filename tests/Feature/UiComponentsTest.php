<?php

use Illuminate\Support\Facades\Blade;

/*
 * คอมโพเนนต์กลางของธีมใหม่ (resources/views/components/ui) ต้อง render ได้และมี state/aria ตามที่ออกแบบ
 * ไม่แตะฐานข้อมูล (รันบน SQLite :memory: ตาม phpunit.xml)
 */

function ui(string $blade, array $data = []): string
{
    return Blade::render($blade, $data);
}

it('renders the step header with n/6 and the colour of each step', function (int $step, string $class) {
    $html = ui('<x-ui.step-header :step="$s" title="เลือกรอบเรือ" back-href="/back" />', ['s' => $step]);

    expect($html)
        ->toContain('เลือกรอบเรือ')
        ->toContain("{$step}/6")
        ->toContain("data-step=\"{$step}\"")
        ->toContain($class)
        ->toContain('href="/back"')
        ->toContain('aria-label="ย้อนกลับ"');
})->with([
    'step 1 blue' => [1, 'bg-step-1'],
    'step 3 green' => [3, 'bg-step-3'],
    'step 5 orange' => [5, 'bg-step-5'],
    'step 6 purple' => [6, 'bg-step-6'],
]);

it('colours the step badge by screen tone while the number follows the position', function () {
    // เที่ยวเดียว: ขั้นที่ 2 จาก 5 เป็นหน้ารอบเรือ (เขียว) แถบความคืบหน้าใช้สีของหน้าจอแต่ละตำแหน่ง
    $html = ui('<x-ui.step-header :step="2" :total="5" tone="green" :tones="$t" title="รอบเรือขาไป" />',
        ['t' => ['blue', 'green', 'green', 'orange', 'purple']]);

    expect($html)->toContain('2/5')->toContain('data-tone="green"')
        ->toMatch('/data-step="2"[^>]*class="bg-green /');
    preg_match_all('/<li class="h-1\.5 rounded-full ([a-z0-9-]+)"/', $html, $m);
    expect($m[1])->toBe(['bg-primary', 'bg-green', 'bg-slate-200', 'bg-slate-200', 'bg-slate-200']);

    // ขั้นสรุปของเที่ยวเดียวอยู่ตำแหน่ง 4 แต่ยังเป็นสีส้ม
    expect(ui('<x-ui.step-header :step="4" :total="5" tone="orange" title="สรุป" />'))
        ->toContain('4/5')->toMatch('/data-step="4"[^>]*class="bg-orange /');
});

it('renders a select with label, options and error wired for screen readers', function () {
    $ok = ui('<x-ui.select label="ท่าเรือต้นทาง" name="outPortId" wire:model.live="outPortId" :options="$o" :selected="2" />',
        ['o' => [1 => 'ท่าเรือตราด', 2 => 'ท่าเรือแหลมงอบ']]);
    $bad = ui('<x-ui.select label="ท่าเรือปลายทาง" name="retPortId" :options="[]" placeholder="ไม่มีท่าให้เลือก" error="ยังไม่มีเรือ" />');

    expect($ok)->toContain('<select')->toContain('for="f-outPortId"')->toContain('id="f-outPortId"')
        ->toContain('wire:model.live="outPortId"')->toContain('ท่าเรือตราด')
        ->toMatch('/<option value="2" selected>ท่าเรือแหลมงอบ<\/option>/')->not->toContain('aria-invalid');
    expect($bad)->toContain('aria-invalid="true"')->toContain('aria-describedby="f-retPortId-error"')
        ->toContain('ยังไม่มีเรือ')->toContain('ไม่มีท่าให้เลือก')->toContain('border-danger');
});

it('renders a date field that shows a numeric dd/mm/yyyy date over an ISO date input', function () {
    $html = ui('<x-ui.date-field label="วันเดินทางขาไป" name="outDate" value="2023-07-20" min="2023-07-01" max="2023-08-15" wire:model.live="outDate" />');

    expect($html)->toContain('20/07/2023')->not->toContain('2566')
        ->toContain('type="date"')->toContain('value="2023-07-20"')
        ->toContain('min="2023-07-01"')->toContain('max="2023-08-15"')
        ->toContain('wire:model.live="outDate"')->toContain('for="f-outDate"')->toContain('id="f-outDate"');

    expect(ui('<x-ui.date-field label="วันกลับ" name="retDate" />'))->toContain('เลือกวันที่');
    expect(ui('<x-ui.date-field label="วันกลับ" name="retDate" value="ไม่ใช่วันที่" error="วันกลับต้องไม่ก่อนวันไป" />'))
        ->toContain('เลือกวันที่')->toContain('aria-invalid="true"')->toContain('วันกลับต้องไม่ก่อนวันไป');
});

it('maps step colours to the CI palette in the theme', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)
        ->toContain('--color-step-1: var(--color-primary)')
        ->toContain('--color-step-2: var(--color-green)')
        ->toContain('--color-step-4: var(--color-green)')
        ->toContain('--color-step-5: var(--color-orange)')
        ->toContain('--color-step-6: var(--color-purple)')
        ->toContain('--color-primary: #0558c8')
        ->toContain('--color-slot: #0474cc')
        ->toContain('--color-orange: #f4720c')
        ->toContain('--color-green: #0c9474')
        ->toContain('--color-navy: #14193a');
});

it('renders button variants as button or link', function () {
    expect(ui('<x-ui.button>ค้นหา</x-ui.button>'))
        ->toContain('<button type="button"')->toContain('bg-primary')->toContain('ค้นหา');
    expect(ui('<x-ui.button variant="orange" type="submit" block>ชำระเงิน</x-ui.button>'))
        ->toContain('type="submit"')->toContain('bg-orange')->toContain('w-full');
    expect(ui('<x-ui.button variant="outline" href="/x">ย้อนกลับ</x-ui.button>'))
        ->toContain('<a href="/x"')->toContain('border-primary')->not->toContain('<button');
});

it('renders time slots in default, selected and full states', function () {
    $default = ui('<x-ui.time-slot time="09:00" note="เหลือ 12 ที่" />');
    $selected = ui('<x-ui.time-slot time="10:30" state="selected" />');
    $full = ui('<x-ui.time-slot time="14:00" state="full" />');

    expect($default)->toContain('09:00')->toContain('เหลือ 12 ที่')->toContain('aria-pressed="false"')->not->toMatch('/\sdisabled(?=[\s>])/');
    expect($selected)->toContain('bg-slot')->toContain('aria-pressed="true"')->toContain('rounded-slot');
    expect($full)->toMatch('/\sdisabled(?=[\s>])/')->toContain('aria-disabled="true"')->toContain('เต็ม');
});

it('renders the stepper with accessible +/- buttons and bound value', function () {
    $html = ui('<x-ui.stepper label="ผู้ใหญ่" :value="1" :min="1" :max="9" name="adults" wire:model="adults" />');

    expect($html)
        ->toContain('aria-label="ลดจำนวนผู้ใหญ่"')
        ->toContain('aria-label="เพิ่มจำนวนผู้ใหญ่"')
        ->toContain('x-modelable="value"')
        ->toContain('wire:model="adults"')
        ->toContain('name="adults"')
        ->toContain('value: 1, min: 1, max: 9');
    // ค่าต่ำสุดแล้ว ปุ่มลดต้องกดไม่ได้ตั้งแต่ render ครั้งแรก
    expect(preg_match_all('/\sdisabled(?=[\s>])/', $html))->toBe(1);
    expect($html)->toMatch('/\sdisabled(?=[\s>])[^>]*aria-label="ลดจำนวนผู้ใหญ่"/');
});

it('renders a radio card with a real radio input', function () {
    $html = ui('<x-ui.radio-card name="trip" value="oneway" title="เที่ยวเดียว" description="ไปอย่างเดียว" checked class="mt-2" wire:model="tripType">450 บาท</x-ui.radio-card>');

    expect($html)
        ->toContain('type="radio"')->toContain('name="trip"')->toContain('value="oneway"')->toContain('checked')
        ->toContain('wire:model="tripType"')->toContain('เที่ยวเดียว')->toContain('ไปอย่างเดียว')->toContain('450 บาท')
        ->toContain('has-checked:border-primary');
    // class ไปอยู่ที่การ์ด ไม่ใช่ input
    expect($html)->toMatch('/<label[^>]*mt-2/');
});

it('renders an input with label, hint and error wired for screen readers', function () {
    $ok = ui('<x-ui.input label="ชื่อผู้จอง" name="name" hint="ตามบัตรประชาชน" required wire:model="name" />');
    $bad = ui('<x-ui.input label="อีเมล" name="email" type="email" error="รูปแบบอีเมลไม่ถูกต้อง" />');

    expect($ok)
        ->toContain('for="f-name"')->toContain('id="f-name"')->toContain('aria-describedby="f-name-hint"')
        ->toContain('required')->toContain('wire:model="name"')->not->toContain('aria-invalid');
    expect($bad)
        ->toContain('type="email"')->toContain('aria-invalid="true"')->toContain('aria-describedby="f-email-error"')
        ->toContain('รูปแบบอีเมลไม่ถูกต้อง')->toContain('border-danger');
});

it('renders the red alert and the orange countdown box', function () {
    expect(ui('<x-ui.alert title="โปรดอ่าน">ชื่อต้องตรงกับบัตร</x-ui.alert>'))
        ->toContain('role="alert"')->toContain('bg-danger-50')->toContain('text-warning')->toContain('โปรดอ่าน')->toContain('ชื่อต้องตรงกับบัตร');
    expect(ui('<x-ui.countdown time="14:59" note="หากเกินเวลา ระบบจะคืนที่นั่ง" />'))
        ->toContain('role="timer"')->toContain('14:59')->toContain('bg-orange-50')->toContain('ชำระเงินภายใน')->toContain('ระบบจะคืนที่นั่ง');
});

it('keeps the default alert red and identical to variant danger', function () {
    $default = ui('<x-ui.alert title="t">ข้อความ</x-ui.alert>');
    expect($default)->toContain('data-variant="danger"')
        ->toContain('border-danger/25')->toContain('bg-danger-50')->toContain('text-danger')->toContain('role="alert"')
        ->and(ui('<x-ui.alert variant="danger" title="t">ข้อความ</x-ui.alert>'))->toBe($default)
        ->and(ui('<x-ui.alert variant="unknown" title="t">ข้อความ</x-ui.alert>'))->toBe($default);
});

it('renders the info alert in soft primary blue and the warning alert in orange', function () {
    $info = ui('<x-ui.alert variant="info">ที่นั่งจะถูกกันไว้</x-ui.alert>');
    expect($info)->toContain('data-variant="info"')->toContain('bg-primary-soft')->toContain('border-primary/30')
        ->toContain('text-primary')->toContain('role="status"')->not->toContain('bg-danger-50')->not->toContain('text-danger');

    $warning = ui('<x-ui.alert variant="warning">ตรวจอีกครั้ง</x-ui.alert>');
    expect($warning)->toContain('data-variant="warning"')->toContain('bg-orange-50')->toContain('border-orange/30')
        ->toContain('text-navy')->toContain('role="alert"')->not->toContain('bg-danger-50');
});

it('defines primary-soft as a theme colour token', function () {
    expect(file_get_contents(resource_path('css/app.css')))->toMatch('/--color-primary-soft:\s*[^;]+;/');
});

it('uses non-default alert variants only where the summary needs them (hold info, expiry warning, notice by type)', function () {
    $tagged = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $file) {
        if (! str_ends_with($file, '.blade.php') || str_contains($file, 'styleguide')) {
            continue;
        }
        preg_match_all('/<x-ui\.alert\b[^>]*>/', file_get_contents($file), $m);
        foreach ($m[0] as $tag) {
            if (str_contains($tag, 'variant=')) {
                $tagged[] = $tag;
            }
        }
    }
    sort($tagged);
    expect($tagged)->toBe([
        '<x-ui.alert :variant="$summaryNoticeVariant" title="กรุณาตรวจสอบ" data-summary-notice class="order-1 split:order-none">',
        '<x-ui.alert variant="info" data-hold-notice class="order-8 split:order-none">',
        '<x-ui.alert variant="warning" data-ret-reset :data-field-error="$retResetIsError">',
        '<x-ui.alert variant="warning" title="หมดเวลากดชำระเงิน">',
    ]);
});

it('renders the bottom nav with search and bookings only', function () {
    $html = ui('<x-ui.bottom-nav active="bookings" />');

    expect($html)
        ->toContain('ค้นหา')->toContain('การจอง')->not->toContain('โปรไฟล์')
        ->toContain('href="'.route('home').'"')
        ->toContain('href="'.route('booking.lookup').'"');
    expect(substr_count($html, 'aria-current="page"'))->toBe(1);
    expect($html)->toMatch('/aria-current="page"[^>]*text-primary/');
});

it('renders the mobile layout with a 480px frame and room for the bottom nav', function () {
    $html = ui('<x-layouts.mobile title="ทดสอบ"><p>เนื้อหา</p><x-slot:bottomNav><x-ui.bottom-nav /></x-slot:bottomNav></x-layouts.mobile>');

    expect($html)
        ->toContain('<title>ทดสอบ</title>')->toContain('max-w-[480px]')->toContain('pb-20')
        ->toContain('เนื้อหา')->toContain('aria-label="เมนูหลัก"')
        // ค่าเริ่มต้นไม่ wide: ไม่มี header เว็บไซต์และไม่มีคลาส split: (หน้าชำระเงิน/สถานะ หน้าตาเดิม)
        ->not->toContain('data-site-header')->not->toContain('split:')->not->toContain('data-shell="wide"');
});

it('renders the wide mobile layout: same 480px frame below split, site header and max-w-site from split up', function () {
    $html = ui('<x-layouts.mobile title="ทดสอบ" :wide="true"><p>เนื้อหา</p></x-layouts.mobile>');

    expect($html)
        ->toContain('data-shell="wide"')
        ->toMatch('/class="mx-auto flex min-h-dvh w-full max-w-\[480px\] flex-col bg-white shadow-sm [^"]*split:max-w-site[^"]*"/')
        ->toMatch('/<header class="[^"]*\bhidden split:block\b[^"]*"[^>]*data-site-header/')
        ->toContain('split:max-w-none')->not->toContain('wide="')->not->toContain('active="');
});

it('hides the style guide outside the local environment', function (string $env) {
    app()->detectEnvironment(fn () => $env);

    $this->get('/dev/styleguide')->assertNotFound();
})->with(['testing', 'production', 'staging']);

it('shows every component on the style guide in the local environment', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->get('/dev/styleguide')->assertOk()->assertSeeInOrder([
        'สี', 'ตัวอักษร Prompt', 'ส่วนหัวขั้นตอน', '1/6', '6/6', 'ปุ่ม', 'ปุ่มเวลา', 'ตัวนับจำนวน',
        'ตัวเลือกแบบการ์ด', 'ช่องกรอก', 'ช่องเลือกและวันที่', '<select', 'type="date"', 'กล่องเตือนและนับถอยหลัง', 'data-variant="danger"', 'data-variant="warning"', 'data-variant="info"', 'role="timer"', 'แถบเมนูล่าง', 'aria-label="เมนูหลัก"',
    ], false);
});

it('keeps the existing pages rendering with the new theme', function () {
    $this->get('/')->assertOk()->assertDontSee('fonts.googleapis.com', false);
    $this->get('/booking-lookup')->assertOk()->assertSee('btn-primary', false);
    $this->get('/login')->assertOk()->assertSee('btn-primary', false);
});

it('loads no font from an external CDN in any layout', function () {
    foreach (glob(resource_path('views/{layouts,components/layouts}/*.blade.php'), GLOB_BRACE) as $file) {
        expect(file_get_contents($file))->not->toContain('fonts.googleapis.com')->not->toContain('fonts.gstatic.com');
    }
    expect(file_get_contents(resource_path('css/fonts.css')))->toContain("font-family: 'Prompt'")->not->toContain('http');
});
