<?php

namespace App\Http\Middleware;

use App\Services\AuthActionRateLimiter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ThrottleAuthAction
{
    public function handle(
        Request $request,
        Closure $next,
        string $action,
        int $maxAttempts = 5,
    ): Response {
        abort_unless(
            app(AuthActionRateLimiter::class)->allow($action, $request->input('email'), $request, $maxAttempts),
            429,
            'Too many authentication attempts. Please wait a minute and try again.',
        );

        return $next($request);
    }
}
