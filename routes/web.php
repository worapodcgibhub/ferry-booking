<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\SlipController;
use App\Livewire\Admin;
use App\Http\Controllers\OmiseWebhookController;
use App\Http\Controllers\PaymentQrController;
use App\Http\Controllers\PaymentReturnController;
use App\Livewire\BookingFlow;
use App\Livewire\BookingLookup;
use App\Livewire\BookingPay;
use App\Livewire\BookingStatus;
use App\Livewire\Home;
use App\Livewire\Reserve;
use Illuminate\Support\Facades\Route;

// ---- ลูกค้า (ไม่ต้องสมัครสมาชิก) ----
Route::get('/', Home::class)->name('home');
// หน้าจองเดิม: ส่งต่อไป /reserve ทุกกรณี (ดู ForwardToReserve) โค้ดยังเก็บไว้ ยังไม่ลบ
Route::get('/book', BookingFlow::class)->name('book')->middleware(\App\Http\Middleware\ForwardToReserve::class);
Route::get('/booking-lookup', BookingLookup::class)->name('booking.lookup');
Route::get('/booking/{token}', BookingStatus::class)->name('booking.show')->where('token', '[A-Za-z0-9]{48}');
Route::get('/booking/{token}/slip', [SlipController::class, 'forCustomer'])->name('booking.slip')->where('token', '[A-Za-z0-9]{48}');

// ---- ชำระเงินออนไลน์ (Omise) ---- หน้าจ่าย/ภาพ QR/หน้ากลับไม่แคช; webhook ยกเว้น CSRF (bootstrap/app.php) และมี rate limit
Route::get('/booking/{token}/pay', BookingPay::class)->name('booking.pay')->where('token', '[A-Za-z0-9]{48}')->middleware('nostore');
Route::get('/booking/{token}/pay/{payment}/qr', PaymentQrController::class)->name('booking.pay.qr')
    ->where('token', '[A-Za-z0-9]{48}')->whereNumber('payment')->middleware(['nostore', 'throttle:60,1']);
Route::get('/pay/return/{returnToken}', PaymentReturnController::class)->name('payment.return')
    ->where('returnToken', '[A-Za-z0-9]{40}')->middleware(['nostore', 'throttle:60,1']);
Route::post('/webhooks/omise', OmiseWebhookController::class)->name('webhooks.omise')->middleware('throttle:120,1');

// Wizard จองเรือแบบใหม่ (mobile-first)
Route::get('/reserve', Reserve\Wizard::class)->name('reserve')->middleware(\App\Http\Middleware\RequireSearch::class);

// Style guide of the shared UI components: local environment only (404 everywhere else, checked per request)
Route::get('/dev/styleguide', fn () => app()->isLocal() ? view('dev.styleguide') : abort(404))->name('dev.styleguide');

// ---- เจ้าหน้าที่ ----
Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt')->middleware('throttle:10,1');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

Route::prefix('admin')->middleware('auth')->group(function () {
    Route::get('/', Admin\Dashboard::class)->name('admin.dashboard');
    Route::get('/bookings', Admin\Bookings::class)->name('admin.bookings');
    Route::get('/bookings/{booking}', Admin\BookingDetail::class)->name('admin.bookings.show');
    Route::get('/passengers', Admin\Passengers::class)->name('admin.passengers');
    Route::get('/slips/{payment}', [SlipController::class, 'forStaff'])->name('admin.slip');

    Route::middleware('owner')->group(function () {
        Route::get('/islands', Admin\Islands::class)->name('admin.islands');
        Route::get('/ports', Admin\Ports::class)->name('admin.ports');
        Route::get('/routes', Admin\Routes::class)->name('admin.routes');
        Route::get('/trips', Admin\Trips::class)->name('admin.trips');
        Route::get('/users', Admin\Users::class)->name('admin.users');
        Route::get('/settings', Admin\Settings::class)->name('admin.settings');
    });
});
