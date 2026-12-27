<?php

use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureTwoFactorAuthenticated;
use App\Http\Middleware\ThrottleAuthAction;
use App\Http\Middleware\TrustConfiguredProxies;
use App\Http\Middleware\VerifyRecaptcha;
use App\Services\CookieConsent;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: [CookieConsent::COOKIE_NAME]);
        $middleware->replace(TrustProxies::class, TrustConfiguredProxies::class);
        $middleware->trustHosts(at: fn (): array => config('app.trusted_hosts', []), subdomains: false);
        $middleware->web(append: [
            EnsureActiveAccount::class,
            EnsureTwoFactorAuthenticated::class,
        ]);
        $middleware->preventRequestForgery(except: [
            'api/webhooks/stripe',
            'stripe/*',
        ]);
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'auth-action-limit' => ThrottleAuthAction::class,
            'recaptcha' => VerifyRecaptcha::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
