<?php

namespace App\Http\Middleware;

use App\Services\TwoFactorAuthentication;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user === null
            || ! app(TwoFactorAuthentication::class)->isEnabled($user)
            || session('two_factor.verified_user_id') === $user->getKey()
            || $request->routeIs('two-factor.challenge')
        ) {
            return $next($request);
        }

        session([
            'two_factor.pending_user_id' => $user->getKey(),
            'two_factor.pending_session_version' => $user->auth_session_version,
            'two_factor.remember' => Auth::viaRemember(),
            'two_factor.intended_url' => $request->fullUrl(),
        ]);
        Auth::guard('web')->logout();

        return redirect()->route('two-factor.challenge');
    }
}
