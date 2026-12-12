<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * URL /reserve ที่ผ่านการตรวจค่าค้นหา (เส้นทางขาไปจริงแรกที่เปิดอยู่ วันนี้ เที่ยวเดียว ผู้ใหญ่ 1 คน)
 * /reserve ต้องมีค่าจากหน้าแรกเสมอ ไม่งั้นถูกส่งกลับหน้าแรก
 */
function reserveUrl(array $override = []): string
{
    $options = app(\App\Services\WizardOptions::class);
    $port = $options->originPorts()->first();
    $route = $options->outboundRoute($port->id, $options->islandsFrom($port->id)->first()->id);

    return route('reserve', array_merge([
        'origin' => $route->origin_port_id, 'dest' => $route->destination_port_id,
        'type' => 'oneway', 'date' => today()->toDateString(), 'adults' => 1,
    ], $override));
}
