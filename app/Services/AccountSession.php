<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class AccountSession
{
    public function login(User $user, bool $remember): void
    {
        $user->refresh();
        abort_unless($user->is_active, 403, 'Your account is inactive.');

        Auth::login($user, $remember);
        Session::regenerate();
        Session::put('auth.session_version', $user->auth_session_version);
    }
}
