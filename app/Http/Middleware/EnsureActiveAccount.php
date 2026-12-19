<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->is_active && Auth::viaRemember() && ! $request->session()->has('auth.session_version')) {
            $request->session()->put('auth.session_version', $user->auth_session_version);
        }

        if ($user->is_active && $request->session()->get('auth.session_version', 0) === $user->auth_session_version) {
            return $next($request);
        }

        $guard = Auth::guard('web');

        if ($guard instanceof SessionGuard) {
            $guard->logoutCurrentDevice();
        } else {
            $guard->logout();
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Your session has ended. Please sign in again.'], 401);
        }

        return redirect()->route('home')->with('status', 'Your session has ended. Please sign in again.');
    }
}
