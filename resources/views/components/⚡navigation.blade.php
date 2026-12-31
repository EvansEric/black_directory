<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component
{
    #[Url(as: 'saved')]
    public bool $savedActive = false;

    public function savedCount(): int
    {
        return Auth::check() ? Auth::user()->savedBusinesses()->count() : 0;
    }

    public function toggleSavedFilter(): void
    {
        $this->savedActive = ! $this->savedActive;
        $this->dispatch('toggle-saved-filter');
    }

    #[On('favorites-updated')]
    public function refreshSavedCount(): void
    {
        // Listening re-renders the component so the Saved count stays current.
    }

    #[On('business-updated')]
    #[On('plan-updated')]
    #[On('avatar-updated')]
    #[On('account-updated')]
    public function refreshPlan(): void
    {
        // Listening re-renders the component so the Current plan row stays current.
    }

    #[On('saved-filter-changed')]
    public function syncSavedFilter(bool $active): void
    {
        $this->savedActive = $active;
    }

    public function logout(): void
    {
        Auth::guard('web')->logout();

        Session::invalidate();
        Session::regenerateToken();

        $this->redirect('/');
    }

}; ?>

<header x-data class="sticky top-0 z-40 border-b border-amber-900/10 bg-white/95 text-slate-900 backdrop-blur-md">
    <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between gap-2 h-16 sm:h-20">
            {{-- Logo --}}
            <a wire:navigate href="/" class="flex min-w-0 items-center gap-2 sm:gap-3">
                <div class="noir-logo-mark flex h-9 w-9 items-center justify-center rounded-xl bg-amber-500 font-serif text-lg font-black text-slate-950 shadow-lg shadow-amber-500/20 sm:h-11 sm:w-11 sm:text-2xl">
                    N
                </div>
                <div class="min-w-0">
                    <span class="noir-logo-wordmark font-serif text-base font-bold tracking-tight text-slate-900 sm:text-2xl">
                        Noir<span class="text-amber-600">Directory</span>
                    </span>
                    <span class="hidden text-[9px] tracking-[0.18em] text-amber-700/80 font-bold uppercase sm:block">
                        Local Black-Owned Excellence
                    </span>
                </div>
            </a>

            {{-- Mobile/Nav actions --}}
            <div class="flex items-center gap-2 sm:gap-3" x-data="{ userMenuOpen: false }">
                <nav class="hidden md:flex items-center gap-6 text-sm font-medium" x-data>
                    @if (! auth()->check() || (! auth()->user()->is_admin && \App\Services\SubscriptionGating::ownerHasVerifiedBusiness(auth()->user())))
                        <a wire:navigate href="{{ route('pricing') }}" class="text-slate-600 hover:text-slate-900 transition-colors">Pricing</a>
                    @endif
                    <a wire:navigate href="{{ route('mission') }}" class="text-slate-600 hover:text-slate-900 transition-colors">Mission</a>
                    @if (config('app.verifier_modal_enabled'))
                        <button type="button" @click="$refs.verifierDialog.showModal()" class="text-slate-600 hover:text-slate-900 transition-colors">Become a Verifier</button>
                    @endif
                    @auth
                        <button
                            wire:click="toggleSavedFilter"
                            class="transition-colors flex items-center space-x-1.5 {{ $savedActive ? 'text-amber-700 font-semibold' : 'text-slate-600 hover:text-slate-900' }}"
                        >
                            <i class="fa-solid fa-heart text-amber-500 text-xs"></i>
                            <span>Saved ({{ $this->savedCount() }})</span>
                        </button>
                    @endauth
                </nav>

                <button
                    type="button"
                    @click="$store.theme.toggle()"
                    class="flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 text-slate-600 transition hover:border-amber-300 hover:text-amber-700 dark:border-slate-700 dark:text-slate-300 dark:hover:border-amber-500 dark:hover:text-amber-400"
                    :title="$store.theme.dark ? 'Switch to light mode' : 'Switch to dark mode'"
                    :aria-label="$store.theme.dark ? 'Switch to light mode' : 'Switch to dark mode'"
                >
                    <i :class="$store.theme.dark ? 'fa-solid fa-sun' : 'fa-solid fa-moon'" class="text-sm"></i>
                </button>

                <button
                    x-data="{ isAuthed: @js(auth()->check()) }"
                    @click="isAuthed ? $dispatch('open-add-modal') : $dispatch('open-auth-modal')"
                    class="inline-flex items-center justify-center rounded-xl bg-gradient-to-r from-amber-600 to-amber-500 px-3 py-2 text-xs font-semibold text-white shadow-lg shadow-amber-900/30 transition hover:from-amber-500 hover:to-amber-400 sm:px-4 sm:py-2.5 sm:text-sm"
                >
                    <i class="fa-solid fa-plus text-[10px] sm:text-xs"></i>
                    <span class="hidden sm:inline sm:ml-2">List Your Business</span>
                </button>

                @auth
                    <div class="relative">
                        <button @click="userMenuOpen = !userMenuOpen" class="flex h-9 w-9 items-center justify-center overflow-hidden rounded-full bg-amber-500 text-sm font-bold text-slate-900 transition hover:bg-amber-400 sm:h-10 sm:w-10">
                            @if (auth()->user()->avatar)
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url(auth()->user()->avatar) }}" alt="{{ auth()->user()->name }} avatar" class="h-full w-full object-cover">
                            @else
                                {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                            @endif
                        </button>

                        <div
                            x-show="userMenuOpen"
                            @click.away="userMenuOpen = false"
                            x-transition
                            style="display: none;"
                            class="absolute right-0 mt-2 w-48 bg-white text-slate-800 rounded-xl shadow-2xl py-2 z-50"
                        >
                            <div class="px-4 py-2 border-b border-slate-100">
                                <p class="text-xs font-semibold text-slate-900 truncate">{{ auth()->user()->name }}</p>
                                <p class="text-[11px] text-slate-400 truncate">{{ auth()->user()->email }}</p>
                            </div>
                            @php
                                $planBusiness = \App\Services\SubscriptionGating::getOwnerPlanBusiness(auth()->user());
                                $currentPlan = \App\Services\SubscriptionGating::TIERS[\App\Services\SubscriptionGating::getOwnerTier(auth()->user())];
                                $planEnds = $planBusiness ? $planBusiness->subscription_ends_at : auth()->user()->pending_plan_ends_at;
                                $planEnding = $planBusiness ? \App\Services\SubscriptionGating::isEnding($planBusiness) : $planEnds !== null;
                            @endphp
                            <a wire:navigate href="{{ route('saved-collections.index') }}" class="block border-b border-slate-100 px-4 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50">
                                <i class="fa-solid fa-bookmark mr-2"></i> Saved Collections
                            </a>
                            @if (! auth()->user()->is_admin)
                                <a wire:navigate href="{{ route('profile') }}" class="block border-b border-slate-100 px-4 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50">
                                    <i class="fa-solid fa-store mr-2"></i> Business Profile
                                </a>
                                <a wire:navigate href="{{ route('settings') }}" class="block border-b border-slate-100 px-4 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50">
                                    <i class="fa-solid fa-gear mr-2"></i> Settings
                                </a>
                                <div class="flex items-center justify-between px-4 py-2 border-b border-slate-100" data-current-plan>
                                    <span>
                                        <span class="block text-[10px] font-semibold uppercase tracking-wide text-slate-400">Current plan</span>
                                        <span class="block text-xs font-bold text-amber-700">{{ $currentPlan['name'] }}</span>
                                        @if (! $planBusiness && $currentPlan['key'] !== 'free')
                                            <span class="block text-[11px] text-slate-500" data-plan-pending>Paid &middot; create a listing to apply it</span>
                                        @endif
                                        @if ($planEnds && $planEnds->isFuture())
                                            <span class="block text-[11px] {{ $planEnding ? 'text-red-600' : 'text-slate-500' }}" data-plan-time-left>
                                                @if ($planBusiness?->subscription_status === 'local_trial')
                                                    Trial ends {{ $planEnds->format('M j, Y') }} &middot; then Free
                                                @elseif ($planBusiness?->subscription_status === 'trialing')
                                                    Trial ends {{ $planEnds->format('M j, Y') }} &middot; billing begins
                                                @elseif ($planEnding)
                                                    Ends {{ $planEnds->diffForHumans() }} &middot; then Free
                                                @else
                                                    Renews {{ $planEnds->diffForHumans() }} ({{ $planEnds->diffInDays(now(), true) < 1 ? 'less than a day' : (int) ceil($planEnds->diffInDays(now(), true)).' days left' }})
                                                @endif
                                            </span>
                                        @endif
                                    </span>
                                    @if (\App\Services\SubscriptionGating::ownerHasVerifiedBusiness(auth()->user()))
                                        <a wire:navigate href="{{ route('pricing') }}" class="text-[11px] font-semibold text-slate-500 transition hover:text-slate-800">
                                            {{ $currentPlan['key'] === 'free' ? 'Upgrade' : 'Manage' }} <i class="fa-solid fa-arrow-right text-[9px]"></i>
                                        </a>
                                    @else
                                        <span class="text-[11px] text-slate-400">Pending verification</span>
                                    @endif
                                </div>
                            @endif
                            @if (auth()->user()->is_admin)
                                <a wire:navigate href="{{ route('admin.dashboard') }}" class="block px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 transition">
                                    <i class="fa-solid fa-shield-halved mr-2"></i> Admin Dashboard
                                </a>
                                <a wire:navigate href="{{ route('settings') }}" class="block px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 transition">
                                    <i class="fa-solid fa-gear mr-2"></i> Settings
                                </a>
                            @endif
                            <button
                                type="button"
                                wire:click="logout"
                                data-toastr-confirm="Are you sure you want to log out?"
                                data-toastr-type="warning"
                                data-toastr-confirm-label="Log out"
                                class="w-full text-left px-4 py-2 text-xs font-medium text-red-600 hover:bg-red-50 transition"
                            >
                                <i class="fa-solid fa-right-from-bracket mr-2"></i> Logout
                            </button>
                        </div>
                    </div>
                @else
                    <button
                        @click="$dispatch('open-auth-modal', { tab: 'login' })"
                        class="hidden text-sm font-semibold text-slate-700 transition hover:text-slate-950 sm:inline-flex"
                    >
                        Login
                    </button>
                    <button
                        @click="$dispatch('open-auth-modal', { tab: 'register' })"
                        class="hidden text-sm font-semibold text-amber-700 transition hover:text-amber-600 sm:inline-flex"
                    >
                        Sign Up
                    </button>
                @endauth
            </div>
        </div>

        <nav class="flex flex-wrap items-center justify-center gap-3 pb-3 text-xs font-medium md:hidden" x-data>
            @if (! auth()->check() || (! auth()->user()->is_admin && \App\Services\SubscriptionGating::ownerHasVerifiedBusiness(auth()->user())))
                <a wire:navigate href="{{ route('pricing') }}" class="text-slate-600 hover:text-slate-900 transition-colors">Pricing</a>
            @endif
            <a wire:navigate href="{{ route('mission') }}" class="text-slate-600 hover:text-slate-900 transition-colors">Mission</a>
            @if (config('app.verifier_modal_enabled'))
                <button type="button" @click="$refs.verifierDialog.showModal()" class="text-slate-600 hover:text-slate-900 transition-colors">Become a Verifier</button>
            @endif
            @auth
                <button
                    wire:click="toggleSavedFilter"
                    class="transition-colors flex items-center space-x-1.5 {{ $savedActive ? 'text-amber-700 font-semibold' : 'text-slate-600 hover:text-slate-900' }}"
                >
                    <i class="fa-solid fa-heart text-amber-500 text-[10px]"></i>
                    <span>Saved ({{ $this->savedCount() }})</span>
                </button>
            @endauth
        </nav>
    </div>

    @if (config('app.verifier_modal_enabled'))
    <template x-teleport="body">
        <dialog
            x-ref="verifierDialog"
            aria-labelledby="verifier-dialog-title"
            aria-describedby="verifier-dialog-description"
            @click.self="$el.close()"
            class="m-auto w-[calc(100%-2rem)] max-w-md rounded-3xl bg-white p-6 text-slate-900 shadow-2xl backdrop:bg-slate-900/60 sm:p-8 dark:bg-slate-900 dark:text-slate-100"
        >
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">Coming soon</p>
                    <h2 id="verifier-dialog-title" class="mt-2 font-serif text-2xl font-bold">Want to become a verifier?</h2>
                </div>
                <button type="button" @click="$refs.verifierDialog.close()" aria-label="Close verifier information" class="rounded-lg p-2 text-slate-500 transition hover:text-slate-900 dark:text-slate-400 dark:hover:text-white">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <p id="verifier-dialog-description" class="mt-4 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                We're exploring a community verifier program to help review Black-owned business listings. Applications are not open yet, and interest is not being collected.
            </p>
            <p class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                Verifier rewards may be considered in the future, but no rewards or cryptocurrency are currently available.
            </p>
            <button type="button" @click="$refs.verifierDialog.close()" class="mt-6 rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-amber-500">Got it</button>
        </dialog>
    </template>
    @endif
</header>
