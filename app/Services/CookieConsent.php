<?php

namespace App\Services;

use Illuminate\Http\Request;

class CookieConsent
{
    public const COOKIE_NAME = 'noir_cookie_consent';

    public function allowsAnalytics(Request $request): bool
    {
        $consent = $request->cookie(self::COOKIE_NAME);

        return is_string($consent)
            && preg_match('/\Av1\.1\.[01]\z/', $consent) === 1;
    }
}
