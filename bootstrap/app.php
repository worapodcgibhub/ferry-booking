<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['owner' => \App\Http\Middleware\EnsureOwner::class, 'nostore' => \App\Http\Middleware\NoStore::class]);
        // webhook ของ Omise ไม่มี CSRF token (ไม่เชื่อ payload อยู่แล้ว ดู OmiseWebhookController)
        $middleware->validateCsrfTokens(except: ['webhooks/omise']);
        // header ความปลอดภัยพื้นฐานทุกคำตอบ (nosniff, SAMEORIGIN, Referrer-Policy, Permissions-Policy) ไม่มี CSP/HSTS ตั้งใจ
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
