<?php

use App\Models\User;
use App\Services\AccountSession;
use App\Services\SafeRedirect;
use App\Services\TwoFactorAuthentication;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts.app')]
#[Title('Two-Factor Authentication | Noir Directory')]
class extends Component
{
    public string $code = '';

    public function mount(): void
    {
        abort_unless(session()->has('two_factor.pending_user_id'), 404);
    }

    public function verify(TwoFactorAuthentication $twoFactor, SafeRedirect $safeRedirect): void
    {
        $userId = session('two_factor.pending_user_id');
        $user = User::find($userId);

        abort_unless($user && $twoFactor->isEnabled($user), 403);

        if (! $user->is_active || session('two_factor.pending_session_version', 0) !== $user->auth_session_version) {
            session()->forget('two_factor');
            $this->addError('code', 'Your session has ended. Please sign in again.');

            return;
        }

        $key = "two-factor:{$user->id}:".request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('code', 'Too many verification attempts. Please wait a minute and try again.');

            return;
        }

        $this->validate([
            'code' => ['required', 'string', 'min:6', 'max:12'],
        ]);

        if (! $twoFactor->verify($user, $this->code)) {
            RateLimiter::hit($key, 60);
            $this->addError('code', 'The authentication code is invalid or has already been used.');

            return;
        }

        RateLimiter::clear($key);
        $remember = (bool) session('two_factor.remember');
        $intended = $safeRedirect->internal(session('two_factor.intended_url'), route('home', absolute: false));

        app(AccountSession::class)->login($user, $remember);
        Session::put('two_factor.verified_user_id', $user->id);
        Session::forget([
            'two_factor.pending_user_id',
            'two_factor.pending_session_version',
            'two_factor.remember',
            'two_factor.intended_url',
        ]);

        $this->redirect($intended);
    }

    public function cancel(): void
    {
        session()->forget('two_factor');
        $this->redirect(route('home'));
    }
};
?>

<div class="flex min-h-screen flex-col bg-slate-50">
    <livewire:navigation />

    <main class="mx-auto flex w-full max-w-lg grow items-center px-4 py-12">
        <section class="w-full rounded-3xl border border-slate-200 bg-white p-7 shadow-lg sm:p-9">
            <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-amber-100 text-amber-700">
                <i class="fa-solid fa-shield-halved text-xl"></i>
            </div>
            <h1 class="mt-5 font-serif text-2xl font-bold text-slate-900">Verify it’s you</h1>
            <p class="mt-2 text-sm text-slate-600">
                Enter the six-digit code from your authenticator app, or use one of your recovery codes.
            </p>

            <form wire:submit="verify" class="mt-6 space-y-4">
                <div>
                    <label for="two-factor-code" class="mb-1 block text-xs font-bold text-slate-700">Authentication code</label>
                    <input
                        id="two-factor-code"
                        wire:model="code"
                        type="text"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="12"
                        autofocus
                        class="w-full rounded-xl border border-slate-300 px-4 py-3 text-center text-lg font-bold tracking-[0.35em] outline-none transition focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20"
                    >
                    @error('code')
                        <p class="mt-2 text-xs font-semibold text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <button
                    type="submit"
                    class="w-full rounded-xl bg-amber-600 px-5 py-3 text-sm font-bold text-white transition hover:bg-amber-500"
                    wire:loading.attr="disabled"
                >
                    Verify and continue
                </button>
            </form>

            <button type="button" wire:click="cancel" class="mt-4 w-full text-sm font-semibold text-slate-500 transition hover:text-slate-800">
                Cancel and return home
            </button>
        </section>
    </main>

    <x-footer />
</div>
