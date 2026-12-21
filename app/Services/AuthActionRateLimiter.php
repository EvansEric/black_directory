<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AuthActionRateLimiter
{
    public function allow(string $action, ?string $account, Request $request, int $maxAttempts = 5): bool
    {
        $ip = (string) $request->ip();
        $account = mb_strtolower(trim((string) $account));
        $accountHash = hash('sha256', $account);
        $keys = [
            "auth:{$action}:ip:".hash('sha256', $ip),
            "auth:{$action}:account:{$accountHash}",
            "auth:{$action}:account-ip:".hash('sha256', $account.'|'.$ip),
        ];

        if (collect($keys)->contains(fn (string $key): bool => RateLimiter::tooManyAttempts($key, $maxAttempts))) {
            return false;
        }

        foreach ($keys as $key) {
            RateLimiter::hit($key, 60);
        }

        return true;
    }
}
