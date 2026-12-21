<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireStripeWebhookSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(filled(config('cashier.webhook.secret')), 503, 'Stripe webhook verification is not configured.');

        return $next($request);
    }
}
