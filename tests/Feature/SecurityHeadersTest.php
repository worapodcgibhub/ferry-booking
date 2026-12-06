<?php

use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
});

function expectBasicSecurityHeaders($res): void
{
    expect($res->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($res->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($res->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin');
    $pp = (string) $res->headers->get('Permissions-Policy');
    foreach (['camera=()', 'microphone=()', 'geolocation=()', 'payment=()'] as $deny) {
        expect($pp)->toContain($deny);
    }
}

it('sends the basic security headers on customer pages', function (string $url) {
    expectBasicSecurityHeaders($this->get($url));
})->with(['/', '/reserve', '/booking-lookup', '/login', '/book?origin=3&dest=5']);

it('sends them on error pages and redirects too', function () {
    expectBasicSecurityHeaders($this->get('/no-such-page')->assertStatus(404));
    expectBasicSecurityHeaders($this->get('/admin')->assertRedirect());
    expectBasicSecurityHeaders($this->get('/up'));
});

it('sends them on admin pages and on the Livewire update endpoint', function () {
    $owner = User::where('email', 'owner@demo.test')->first();
    expectBasicSecurityHeaders($this->actingAs($owner)->get('/admin/bookings')->assertOk());
    // Livewire POST (ไม่มี payload ที่ถูกต้อง แต่คำตอบต้องมี header เหมือนกัน)
    expectBasicSecurityHeaders($this->post('/livewire/update', []));
});

it('does not add CSP or HSTS in this round (CSP needs nonces for Livewire/Alpine, HSTS belongs on the host)', function () {
    $res = $this->get('/');
    expect($res->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and($res->headers->has('Content-Security-Policy-Report-Only'))->toBeFalse()
        ->and($res->headers->has('Strict-Transport-Security'))->toBeFalse();
});

it('keeps a header a controller set itself', function () {
    Route::get('/_t/custom-frame', fn () => response('x')->header('X-Frame-Options', 'DENY'));
    expect($this->get('/_t/custom-frame')->headers->get('X-Frame-Options'))->toBe('DENY');
});

it('lists exactly the four agreed headers', function () {
    expect(array_keys(SecurityHeaders::HEADERS))->toBe(['X-Content-Type-Options', 'X-Frame-Options', 'Referrer-Policy', 'Permissions-Policy']);
});
