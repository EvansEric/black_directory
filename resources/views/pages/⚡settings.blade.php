<?php

use App\Services\AccountDeletionService;
use App\Services\AuthActionRateLimiter;
use App\Services\TwoFactorAuthentication;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new
#[Layout('layouts.app')]
#[Title('Account Settings | Noir Directory')]
class extends Component
{
    use WithFileUploads;

    public $avatarUpload;
    public string $name = '';
    public string $currentPassword = '';
    public string $newPassword = '';
    public string $newPasswordConfirmation = '';
    public string $sessionConfirmationPassword = '';
    public bool $businessStatusEmailEnabled = true;
    public bool $twoFactorSetup = false;
    public string $twoFactorQrCode = '';
    public string $twoFactorSecret = '';
    public string $twoFactorConfirmation = '';
    public string $twoFactorActionCode = '';
    /** @var list<string> */
    public array $twoFactorRecoveryCodes = [];

    public function mount(): void
    {
        abort_unless(Auth::check(), 403);

        $user = Auth::user();
        $this->name = $user->name;
        $this->businessStatusEmailEnabled = (bool) $user->business_status_email_enabled;
    }

    public function updateAccount(): void
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $passwordChanged = filled($this->newPassword);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'currentPassword' => [$passwordChanged ? 'required' : 'nullable', 'current_password'],
            'newPassword' => ['nullable', 'string', Password::defaults(), 'same:newPasswordConfirmation'],
            'newPasswordConfirmation' => ['required_with:newPassword', 'string'],
        ]);

        $attributes = ['name' => $validated['name']];

        if ($passwordChanged) {
            $attributes['password'] = $validated['newPassword'];
            $attributes['auth_session_version'] = $user->auth_session_version + 1;
        }

        $user->forceFill($attributes)->save();

        if ($passwordChanged) {
            Session::put('auth.session_version', $user->auth_session_version);
        }

        $this->reset(['currentPassword', 'newPassword', 'newPasswordConfirmation']);
        $this->dispatch('account-updated');
        session()->flash('status', 'Your account details were saved.');
    }

    public function saveEmailPreferences(): void
    {
        $user = Auth::user();
        abort_unless($user, 403);
        $this->validate(['businessStatusEmailEnabled' => ['required', 'boolean']]);

        $user->forceFill([
            'business_status_email_enabled' => $this->businessStatusEmailEnabled,
        ])->save();

        session()->flash('status', 'Your email preferences were saved.');
    }

    public function setBusinessStatusEmailEnabled(bool $enabled): void
    {
        $this->businessStatusEmailEnabled = $enabled;
    }

    /**
     * @return Collection<int, object>
     */
    public function activeSessions(): Collection
    {
        $user = Auth::user();
        abort_unless($user, 403);

        if (config('session.driver') !== 'database') {
            return collect();
        }

        return DB::table(config('session.table'))
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->limit(10)
            ->get();
    }

    public function logoutOtherSessions(): void
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $this->validate([
            'sessionConfirmationPassword' => ['required', 'current_password'],
        ]);

        $user->forceFill([
            'auth_session_version' => $user->auth_session_version + 1,
        ])->save();
        Session::put('auth.session_version', $user->auth_session_version);

        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))
                ->where('user_id', $user->getKey())
                ->where('id', '!=', Session::getId())
                ->delete();
        }

        $this->reset('sessionConfirmationPassword');
        session()->flash('status', 'You have been signed out of your other sessions.');
    }

    public function updatedAvatarUpload(): void
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $this->validate([
            'avatarUpload' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $path = $this->avatarUpload->store('avatars', 'public');
        $previousAvatar = $user->avatar;

        $user->forceFill(['avatar' => $path])->save();

        if ($previousAvatar && ! str_starts_with($previousAvatar, 'http')) {
            Storage::disk('public')->delete($previousAvatar);
        }

        $this->reset('avatarUpload');
        $this->dispatch('avatar-updated');
        session()->flash('status', 'Your avatar has been updated.');
    }

    public function removeAvatar(): void
    {
        $user = Auth::user();
        abort_unless($user, 403);

        if ($user->avatar && ! str_starts_with($user->avatar, 'http')) {
            Storage::disk('public')->delete($user->avatar);
        }

        $user->forceFill(['avatar' => null])->save();
        $this->dispatch('avatar-updated');
        session()->flash('status', 'Your avatar has been removed.');
    }

    public function beginTwoFactor(TwoFactorAuthentication $twoFactor): void
    {
        $user = Auth::user();
        abort_unless($user && ! $twoFactor->isEnabled($user), 403);
        if (! $this->allowTwoFactorAction($user->getKey(), 'enroll')) {
            return;
        }

        $enrollment = $twoFactor->createEnrollment($user);
        session(['two_factor.enrollment_secret' => $enrollment['secret']]);
        $this->twoFactorSetup = true;
        $this->twoFactorQrCode = $enrollment['qr_code'];
        $this->twoFactorSecret = $enrollment['secret'];
    }

    public function cancelTwoFactor(): void
    {
        session()->forget('two_factor.enrollment_secret');
        $this->reset(['twoFactorSetup', 'twoFactorQrCode', 'twoFactorSecret', 'twoFactorConfirmation']);
    }

    public function confirmTwoFactor(TwoFactorAuthentication $twoFactor): void
    {
        $user = Auth::user();
        abort_unless($user, 403);
        if (! $this->allowTwoFactorAction($user->getKey(), 'confirm')) {
            return;
        }

        $this->validate([
            'twoFactorConfirmation' => ['required', 'digits:6'],
        ]);

        $secret = session('two_factor.enrollment_secret');
        abort_unless($user && is_string($secret), 403);

        $codes = $twoFactor->enable($user, $secret, $this->twoFactorConfirmation);

        if ($codes === []) {
            $this->addError('twoFactorConfirmation', 'The code is invalid. Check your authenticator app and try again.');

            return;
        }

        session()->forget('two_factor.enrollment_secret');
        session(['two_factor.verified_user_id' => $user->getKey()]);
        $this->reset(['twoFactorSetup', 'twoFactorQrCode', 'twoFactorSecret', 'twoFactorConfirmation']);
        $this->twoFactorRecoveryCodes = $codes;
        session()->flash('status', 'Two-factor authentication is now enabled.');
    }

    public function disableTwoFactor(TwoFactorAuthentication $twoFactor): void
    {
        $user = Auth::user();
        abort_unless($user, 403);
        if (! $this->allowTwoFactorAction($user->getKey(), 'disable')) {
            return;
        }

        $this->validate([
            'twoFactorActionCode' => ['required', 'string', 'min:6'],
        ]);

        if (! $twoFactor->disable($user, $this->twoFactorActionCode)) {
            $this->addError('twoFactorActionCode', 'The authentication code is invalid.');

            return;
        }

        $this->reset(['twoFactorActionCode', 'twoFactorRecoveryCodes']);
        session()->flash('status', 'Two-factor authentication has been disabled.');
    }

    public function regenerateRecoveryCodes(TwoFactorAuthentication $twoFactor): void
    {
        $user = Auth::user();
        abort_unless($user, 403);
        if (! $this->allowTwoFactorAction($user->getKey(), 'recovery-codes')) {
            return;
        }

        $this->validate([
            'twoFactorActionCode' => ['required', 'string', 'min:6'],
        ]);

        $codes = $twoFactor->regenerateRecoveryCodes($user, $this->twoFactorActionCode);

        if ($codes === []) {
            $this->addError('twoFactorActionCode', 'The authentication code is invalid.');

            return;
        }

        $this->reset('twoFactorActionCode');
        $this->twoFactorRecoveryCodes = $codes;
        session()->flash('status', 'New recovery codes have been generated. Save them now.');
    }

    public function deleteAccount(AccountDeletionService $accounts): void
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $accounts->delete($user);

        Auth::forgetGuards();
        Session::invalidate();
        Session::regenerateToken();

        $this->redirect('/', navigate: true);
    }

    private function allowTwoFactorAction(int|string $userId, string $action): bool
    {
        if (app(AuthActionRateLimiter::class)->allow(
            "two-factor-{$action}",
            (string) $userId,
            request(),
            10,
        )) {
            return true;
        }

        $this->dispatch('toastr', message: 'Too many security-setting attempts. Please wait a minute and try again.');

        return false;
    }
};
?>

<div class="flex min-h-screen flex-col bg-slate-50">
    <livewire:navigation />

    @if (session('status'))
        <x-toastr-message :message="session('status')" />
    @endif

    <main class="mx-auto w-full max-w-4xl grow px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <div class="mb-8">
            <p class="text-xs font-bold uppercase tracking-wider text-amber-700">User dashboard</p>
            <h1 class="mt-2 font-serif text-3xl font-bold text-slate-900">Account settings</h1>
            <p class="mt-2 text-sm text-slate-600">Manage your account details, security, and preferences.</p>
        </div>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-5">
                <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Account</p>
                <h2 class="mt-2 text-lg font-bold text-slate-900">Personal details</h2>
                <p class="mt-1 text-sm text-slate-500">Update your name or password. Your account email cannot be changed.</p>
            </div>
            <form wire:submit="updateAccount" class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="account-name" class="block text-sm font-bold text-slate-800">Name</label>
                    <input id="account-name" wire:model="name" type="text" autocomplete="name" required
                        class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20">
                    @error('name') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <p class="block text-sm font-bold text-slate-800">Email address</p>
                    <div id="account-email" class="mt-2 w-full rounded-xl border border-slate-300 bg-slate-100 px-4 py-2.5 text-sm text-slate-700">
                        {{ auth()->user()->email }}
                    </div>
                    @if (auth()->user()->hasVerifiedEmail())
                        <p class="mt-1 text-xs text-emerald-700">Verified email address</p>
                    @else
                        <p class="mt-1 text-xs text-amber-700">Email not verified</p>
                    @endif
                    <p class="mt-1 text-xs text-slate-500">Email addresses are fixed and cannot be changed from settings.</p>
                </div>
                <div>
                    <label for="account-new-password" class="block text-sm font-bold text-slate-800">New password <span class="font-normal text-slate-500">(optional)</span></label>
                    <input id="account-new-password" wire:model="newPassword" type="password" autocomplete="new-password"
                        class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20">
                    @error('newPassword') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="account-password-confirmation" class="block text-sm font-bold text-slate-800">Confirm new password</label>
                    <input id="account-password-confirmation" wire:model="newPasswordConfirmation" type="password" autocomplete="new-password"
                        class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20">
                    @error('newPasswordConfirmation') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="account-current-password" class="block text-sm font-bold text-slate-800">Current password <span class="font-normal text-slate-500">(required to change email or password)</span></label>
                    <input id="account-current-password" wire:model="currentPassword" type="password" autocomplete="current-password"
                        class="mt-2 w-full max-w-md rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20">
                    @error('currentPassword') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="rounded-xl bg-amber-600 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-amber-500">
                        Save account details
                    </button>
                </div>
            </form>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" data-avatar-control>
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center">
                <div class="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-full bg-amber-500 text-3xl font-bold text-slate-900">
                    @if (auth()->user()->avatar)
                        <img src="{{ Storage::disk('public')->url(auth()->user()->avatar) }}" alt="{{ auth()->user()->name }} avatar" class="h-full w-full object-cover">
                    @else
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    @endif
                </div>

                <div class="min-w-0 grow">
                    <h2 class="text-lg font-bold text-slate-900">Profile avatar</h2>
                    <p class="mt-1 text-sm text-slate-500">Upload a JPG, PNG, or WebP image up to 2 MB.</p>
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <label for="avatar-upload-{{ auth()->id() }}" class="cursor-pointer rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-amber-500">
                            <i class="fa-solid fa-camera mr-2"></i>{{ auth()->user()->avatar ? 'Change avatar' : 'Add avatar' }}
                        </label>
                        <input
                            id="avatar-upload-{{ auth()->id() }}"
                            wire:model.live="avatarUpload"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="sr-only"
                            aria-label="Upload profile avatar"
                        >
                        @if (auth()->user()->avatar)
                            <button
                                type="button"
                                wire:click="removeAvatar"
                                data-toastr-confirm="Remove your profile avatar?"
                                data-toastr-type="warning"
                                data-toastr-confirm-label="Remove avatar"
                                class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:border-red-300 hover:bg-red-50 hover:text-red-700"
                            >
                                Remove avatar
                            </button>
                        @endif
                    </div>
                    @error('avatarUpload')
                        <p class="mt-2 text-sm font-semibold text-red-600">{{ $message }}</p>
                    @enderror
                    <p wire:loading wire:target="avatarUpload" class="mt-2 text-sm text-slate-500">Uploading...</p>
                </div>
            </div>
        </section>

        <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Email preferences</p>
            <h2 class="mt-2 text-lg font-bold text-slate-900">Business listing updates</h2>
            <p class="mt-2 max-w-2xl text-sm text-slate-600">Choose whether we email you when a business listing you own is verified or its verification status changes.</p>
            <form wire:submit="saveEmailPreferences" class="mt-5">
                <label class="flex items-start gap-3 text-sm text-slate-700">
                    <input @checked($businessStatusEmailEnabled) wire:change="setBusinessStatusEmailEnabled($event.target.checked)" type="checkbox" class="mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                    <span>Send me business listing status emails</span>
                </label>
                @error('businessStatusEmailEnabled') <p class="mt-2 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                <button type="submit" class="mt-4 rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50">
                    Save email preferences
                </button>
            </form>
        </section>

        <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Appearance</p>
            <h2 class="mt-2 text-lg font-bold text-slate-900">Theme</h2>
            <p class="mt-2 text-sm text-slate-600">Your choice is saved in this browser.</p>
            <button type="button" @click="$store.theme.toggle()" class="mt-4 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:border-amber-300 hover:bg-amber-50">
                <i :class="$store.theme.dark ? 'fa-solid fa-sun' : 'fa-solid fa-moon'" class="mr-2"></i>
                <span x-text="$store.theme.dark ? 'Switch to light mode' : 'Switch to dark mode'"></span>
            </button>
        </section>

        <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" data-two-factor-settings>
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Security</p>
                    <h2 class="mt-2 text-lg font-bold text-slate-900">Two-factor authentication</h2>
                    <p class="mt-2 max-w-2xl text-sm text-slate-600">
                        Require a code from an authenticator app when you sign in.
                    </p>
                </div>
                @if (auth()->user()->two_factor_confirmed_at)
                    <span class="inline-flex shrink-0 items-center rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800">
                        <i class="fa-solid fa-check mr-1"></i> Enabled
                    </span>
                @else
                    <span class="inline-flex shrink-0 items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700">Disabled</span>
                @endif
            </div>

            @if ($twoFactorRecoveryCodes !== [])
                <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-5">
                    <h3 class="font-bold text-amber-950">Save your recovery codes</h3>
                    <p class="mt-1 text-sm text-amber-800">Each code can be used once. Store them somewhere secure before leaving this page.</p>
                    <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ($twoFactorRecoveryCodes as $recoveryCode)
                            <code class="rounded-lg bg-white px-3 py-2 text-center text-sm font-bold text-slate-800">{{ $recoveryCode }}</code>
                        @endforeach
                    </div>
                </div>
            @endif

            @if (auth()->user()->two_factor_confirmed_at)
                <div class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-5">
                    <label for="two-factor-action-code" class="block text-sm font-bold text-slate-800">Authenticator or recovery code</label>
                    <input
                        id="two-factor-action-code"
                        wire:model="twoFactorActionCode"
                        type="text"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="12"
                        class="mt-2 w-full max-w-xs rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20"
                    >
                    @error('twoFactorActionCode')
                        <p class="mt-2 text-xs font-semibold text-red-600">{{ $message }}</p>
                    @enderror
                    <div class="mt-4 flex flex-wrap gap-3">
                        <button type="button" wire:click="regenerateRecoveryCodes" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-white">
                            Regenerate recovery codes
                        </button>
                        <button
                            type="button"
                            wire:click="disableTwoFactor"
                            data-toastr-confirm="Disable two-factor authentication for your account?"
                            data-toastr-type="warning"
                            data-toastr-confirm-label="Disable 2FA"
                            class="rounded-xl border border-red-300 px-4 py-2.5 text-sm font-bold text-red-700 transition hover:bg-red-50"
                        >
                            Disable 2FA
                        </button>
                    </div>
                </div>
            @elseif ($twoFactorSetup)
                <div class="mt-6 grid gap-6 md:grid-cols-[220px_1fr]">
                    <div class="flex items-center justify-center rounded-xl border border-slate-200 bg-white p-4">
                        {!! $twoFactorQrCode !!}
                    </div>
                    <div>
                        <p class="text-sm text-slate-600">Scan this QR code with your authenticator app, or enter this setup key:</p>
                        <code class="mt-3 block break-all rounded-lg bg-slate-100 p-3 text-sm font-bold text-slate-900">{{ $twoFactorSecret }}</code>
                        <label for="two-factor-confirmation" class="mt-5 block text-sm font-bold text-slate-800">Six-digit verification code</label>
                        <input
                            id="two-factor-confirmation"
                            wire:model="twoFactorConfirmation"
                            type="text"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="6"
                            class="mt-2 w-full max-w-xs rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20"
                        >
                        @error('twoFactorConfirmation')
                            <p class="mt-2 text-xs font-semibold text-red-600">{{ $message }}</p>
                        @enderror
                        <div class="mt-4 flex gap-3">
                            <button type="button" wire:click="confirmTwoFactor" class="rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-amber-500">
                                Verify and enable
                            </button>
                            <button type="button" wire:click="cancelTwoFactor" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50">
                                Cancel
                            </button>
                        </div>
                    </div>
                </div>
            @else
                <button type="button" wire:click="beginTwoFactor" class="mt-5 rounded-xl bg-slate-900 px-5 py-3 text-sm font-bold text-white transition hover:bg-slate-800">
                    <i class="fa-solid fa-shield-halved mr-2"></i> Set up 2FA
                </button>
            @endif
        </section>

        <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Security</p>
            <h2 class="mt-2 text-lg font-bold text-slate-900">Active sessions</h2>
            <p class="mt-2 text-sm text-slate-600">Review signed-in sessions and sign out other devices.</p>
            @if (config('session.driver') === 'database')
                <ul class="mt-4 divide-y divide-slate-100">
                    @forelse ($this->activeSessions() as $activeSession)
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-sm font-bold text-slate-800">
                                    {{ $activeSession->id === session()->getId() ? 'This device' : 'Signed-in device' }}
                                </span>
                                <span class="text-xs text-slate-500">{{ date('M j, Y g:i A', $activeSession->last_activity) }}</span>
                            </div>
                            <p class="mt-1 text-xs text-slate-600">{{ $activeSession->ip_address ?: 'IP address unavailable' }}</p>
                            <p class="mt-1 break-words text-xs text-slate-500">{{ Str::limit($activeSession->user_agent ?: 'Device information unavailable', 160) }}</p>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-500">No session records are available.</li>
                    @endforelse
                </ul>
            @else
                <p class="mt-4 text-sm text-slate-500">Your session storage does not provide a list of active devices, but you can still sign out other sessions below.</p>
            @endif
            <div class="mt-5 border-t border-slate-100 pt-5">
                <label for="session-confirmation-password" class="block text-sm font-bold text-slate-800">Current password</label>
                <input id="session-confirmation-password" wire:model="sessionConfirmationPassword" type="password" autocomplete="current-password"
                    class="mt-2 w-full max-w-md rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20">
                @error('sessionConfirmationPassword') <p class="mt-2 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                <button type="button" wire:click="logoutOtherSessions" class="mt-3 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50">
                    Sign out other sessions
                </button>
            </div>
        </section>

        <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Privacy</p>
            <h2 class="mt-2 text-lg font-bold text-slate-900">Your account data</h2>
            <p class="mt-2 max-w-2xl text-sm text-slate-600">Download a copy of your account details, business listings, saved businesses, reviews, and claims.</p>
            <p class="mt-3 max-w-2xl text-sm text-slate-600">Your account email, password, security settings, and saved businesses are private. Details you add to a verified business listing may be visible to directory visitors.</p>
            <a href="{{ route('settings.export') }}" class="mt-4 inline-flex rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50">
                <i class="fa-solid fa-download mr-2"></i> Download my data
            </a>
        </section>

        @unless (auth()->user()->is_admin)
            <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Business</p>
                <h2 class="mt-2 text-lg font-bold text-slate-900">Plan and billing</h2>
                <p class="mt-2 text-sm text-slate-600">Review or change the plan for your business listing.</p>
                <button type="button" x-data @click="$dispatch('open-subscription-modal')" class="mt-4 rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-slate-800">
                    Manage plan and billing
                </button>
            </section>
        @endunless

        <section class="mt-8 rounded-2xl border border-red-200 bg-white p-6 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Danger zone</p>
            <h2 class="mt-2 text-lg font-bold text-slate-900">Delete account</h2>
            <p class="mt-2 max-w-2xl text-sm text-slate-600">
                Permanently delete your account, business listings, and associated content. Active subscriptions will be canceled. This action cannot be undone.
            </p>
            <button
                type="button"
                wire:click="deleteAccount"
                data-toastr-confirm="Delete your account, businesses, and associated content? This cannot be undone."
                data-toastr-type="danger"
                data-toastr-confirm-label="Delete my account"
                class="mt-5 rounded-xl bg-red-600 px-5 py-3 text-sm font-bold text-white transition hover:bg-red-500"
            >
                <i class="fa-solid fa-trash mr-2"></i> Delete Account
            </button>
        </section>
    </main>

    <x-footer />
    @unless (auth()->user()->is_admin)
        <livewire:subscription-modal />
    @endunless
</div>
