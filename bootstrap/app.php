<?php

use App\Http\Middleware\EnsureStaffPasswordChanged;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\VerifyAccountSession;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxies = env('TRUSTED_PROXIES', '*');
        $middleware->trustProxies(
            at: is_string($trustedProxies) && str_contains($trustedProxies, ',')
                ? array_values(array_filter(array_map('trim', explode(',', $trustedProxies))))
                : ($trustedProxies ?: '*')
        );
        $middleware->web(append: [SetLocale::class, VerifyAccountSession::class, EnsureStaffPasswordChanged::class, SecurityHeaders::class]);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, SetLocale::class);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, VerifyAccountSession::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

// Allow explicit cache paths on Windows drives, including the local temp drive.
if (PHP_OS_FAMILY === 'Windows') {
    $app->addAbsoluteCachePathPrefix(substr(sys_get_temp_dir(), 0, 2).DIRECTORY_SEPARATOR);
}

return $app;
