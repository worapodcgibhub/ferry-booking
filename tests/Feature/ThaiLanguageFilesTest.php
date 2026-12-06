<?php

use Illuminate\Support\Facades\Lang;

// ข้อความที่ผู้ใช้เห็นต้องเป็นภาษาไทยทั้งหมด: ถ้า key ไม่มีในไฟล์ lang Laravel จะคืนชื่อ key กลับมา (เช่น "pagination.next")

it('uses Thai as the application locale', function () {
    expect(config('app.locale'))->toBe('th');
    expect(app()->getLocale())->toBe('th');
});

it('has a Thai translation for every language key the app can show', function (string $key) {
    expect(Lang::has($key, 'th'))->toBeTrue("missing th translation: {$key}");
    expect(trans($key, [], 'th'))->not->toBe($key);
})->with([
    'pagination.previous', 'pagination.next',
    'auth.failed', 'auth.password', 'auth.throttle',
    'passwords.reset', 'passwords.sent', 'passwords.throttled', 'passwords.token', 'passwords.user',
    'validation.required', 'validation.string', 'validation.in', 'validation.regex', 'validation.email', 'validation.integer',
    'validation.min.numeric', 'validation.min.string', 'validation.max.string', 'validation.max.numeric', 'validation.max.file',
    'validation.date', 'validation.exists', 'validation.unique', 'validation.different', 'validation.url',
    'validation.after_or_equal', 'validation.before_or_equal', 'validation.file', 'validation.image', 'validation.mimes',
]);

it('names every validated form field in Thai so messages never show a raw property name', function () {
    $fields = ['amount', 'areaId', 'boardingPoint', 'capacity', 'childPrice', 'contact', 'contactEmail', 'contactName', 'contactPhone', 'cover',
        'departDate', 'description', 'destinationId', 'duration', 'editCapacity', 'editDeparts', 'editPrice', 'editStatus', 'email', 'fromDate',
        'headline', 'islandId', 'location', 'mapUrl', 'name', 'newArea', 'note', 'originId', 'passengers', 'password', 'price', 'provider',
        'reference', 'returnDate', 'role', 'routeId', 'slip', 'slug', 'sortOrder', 'times', 'toDate', 'transferredAt', 'tripType'];
    foreach ($fields as $f) {
        expect(trans("validation.attributes.{$f}", [], 'th'))->not->toBe("validation.attributes.{$f}");
    }
});

it('renders pagination in Thai: summary, previous/next labels and aria-labels', function () {
    $items = collect(range(1, 32));
    $page2 = new \Illuminate\Pagination\LengthAwarePaginator($items->forPage(2, 15)->values(), 32, 15, 2, ['path' => '/x']);
    $html = view('pagination.admin', ['paginator' => $page2])->render();
    expect($html)->toContain('แสดง')->toContain('16–30')->toContain('จาก')->toContain('32')->toContain('รายการ')
        ->toContain('ก่อนหน้า')->toContain('ถัดไป')->toContain('aria-label="ไปหน้าก่อนหน้า"')->toContain('aria-label="ไปหน้าถัดไป"')
        ->toContain('หน้า 2 / 3')
        ->not->toContain('Showing')->not->toContain('results')->not->toContain('pagination.');
    $first = new \Illuminate\Pagination\LengthAwarePaginator($items->forPage(1, 15)->values(), 32, 15, 1, ['path' => '/x']);
    expect(view('pagination.admin', ['paginator' => $first])->render())->toContain('1–15');
});

it('shows a Thai summary and no navigation when everything fits on one page', function () {
    $p = new \Illuminate\Pagination\LengthAwarePaginator(collect(range(1, 5)), 5, 15, 1, ['path' => '/x']);
    $html = view('pagination.admin', ['paginator' => $p])->render();
    expect($html)->toContain('1–5')->toContain('5')->not->toContain('ถัดไป');
});

it('uses the Thai pagination view on every paginated admin list', function () {
    foreach (glob(resource_path('views/livewire/**/*.blade.php')) + glob(resource_path('views/livewire/*/*.blade.php')) as $file) {
        $src = file_get_contents($file);
        if (preg_match_all('/->links\(([^)]*)\)/', $src, $m)) {
            foreach ($m[1] as $arg) {
                expect($arg)->toBe("'pagination.admin'", basename($file).' uses the default (English) pagination view');
            }
        }
    }
});
