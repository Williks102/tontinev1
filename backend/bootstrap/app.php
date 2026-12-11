<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(append: [\App\Http\Middleware\EnforceMinAppVersion::class]);
        $middleware->alias([
            'feexpay.signature' => \App\Http\Middleware\VerifyFeexPaySignature::class,
            'paystack.signature' => \App\Http\Middleware\VerifyPaystackSignature::class,
            'not.banned' => \App\Http\Middleware\EnsureNotBanned::class,
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
            'admin.mfa' => \App\Http\Middleware\EnsureAdminMfa::class,
            'phone.verified' => \App\Http\Middleware\EnsurePhoneVerified::class,
            'identity.verified' => \App\Http\Middleware\EnsureIdentityVerified::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        \Sentry\Laravel\Integration::handles($exceptions);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
