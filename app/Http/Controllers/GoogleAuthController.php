<?php

namespace App\Http\Controllers;

use App\Services\AccountSession;
use App\Services\GoogleAuthenticator;
use App\Services\PendingPlanSelection;
use App\Services\SafeRedirect;
use App\Services\SubscriptionGating;
use App\Services\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SocialiteRedirect;

class GoogleAuthController extends Controller
{
    public function redirect(): SocialiteRedirect
    {
        if (! $this->isConfigured()) {
            return $this->notConfigured();
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(
        GoogleAuthenticator $authenticator,
        TwoFactorAuthentication $twoFactor,
        SafeRedirect $safeRedirect,
    ): RedirectResponse {
        if (! $this->isConfigured()) {
            return $this->notConfigured();
        }

        try {
            $user = $authenticator->resolveUser(Socialite::driver('google')->user());
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('home')->with('status', 'Google sign-in failed. Please try again.');
        }

        if (! $user->is_active) {
            return redirect()->route('home')->with('status', 'Your account is inactive. Please contact support.');
        }

        $selection = app(PendingPlanSelection::class);

        if ($selection->exists() && SubscriptionGating::ownerHasVerifiedBusiness($user)) {
            $destination = route('pricing', absolute: false);
        } else {
            $selection->forget();
            $destination = $safeRedirect->internal(redirect()->getIntendedUrl(), route('home', absolute: false));
        }

        if ($twoFactor->isEnabled($user)) {
            request()->session()->put('two_factor.pending_user_id', $user->id);
            request()->session()->put('two_factor.pending_session_version', $user->auth_session_version);
            request()->session()->put('two_factor.remember', true);
            request()->session()->put('two_factor.intended_url', $destination);

            return redirect()->route('two-factor.challenge');
        }

        app(AccountSession::class)->login($user, remember: true);

        return redirect()->to($destination);
    }

    private function notConfigured(): RedirectResponse
    {
        return redirect()->route('home')->with('status', 'Google sign-in is not set up yet.');
    }

    private function isConfigured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }
}
