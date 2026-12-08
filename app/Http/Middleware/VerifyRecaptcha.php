<?php

namespace App\Http\Middleware;

use App\Services\Recaptcha;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyRecaptcha
{
    public function handle(Request $request, Closure $next, string $action): Response
    {
        app(Recaptcha::class)->verifyOrFail($request->input('recaptcha_token'), $action, $request);

        return $next($request);
    }
}
