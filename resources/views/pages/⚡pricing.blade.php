<?php

use App\Services\SubscriptionGating;
use App\Services\PendingPlanSelection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts.app')]
#[Title('Listing Plans & Pricing | Noir Directory')]
class extends Component
{
    public ?array $resumePlan = null;

    public array $plans = [
        [
            'key' => 'free',
            'name' => 'Free',
            'description' => 'Get your business listed in the directory at no cost.',
            'monthly' => '0.00',
            'annual' => null,
            'features' => ['1 Business Listing', 'Business Profile & Directory Placement', 'Business Contact Information', 'Logo & Business Image'],
        ],
        [
            'key' => 'standard',
            'name' => 'Standard',
            'description' => 'Essential custom branding for growing local businesses.',
            'monthly' => '4.99',
            'annual' => '47.90',
            'features' => ['Everything in Free Plan', 'Custom Website Link', 'Dining & Food Photo Gallery', 'Rich Business Description', 'Social Media Links'],
        ],
        [
            'key' => 'pro',
            'name' => 'Pro',
            'description' => 'Priority placement for growing local businesses.',
            'monthly' => '9.99',
            'annual' => '95.90',
            'features' => ['Up to 5 Business Listings', 'Priority Search Placement', 'Featured in Search Results with a Featured Badge', 'Custom Page Builder', 'Virtual Business Card with QR Code', '30-Day Business Analytics', 'All Standard Features'],
            'popular' => true,
        ],
    ];

    public function mount(PendingPlanSelection $selection): void
    {
        if (Auth::check() && (Auth::user()->is_admin || ! SubscriptionGating::ownerHasVerifiedBusiness(Auth::user()))) {
            $selection->forget();
            $this->redirect('/');
            return;
        }

        if (Auth::check()) {
            $this->resumePlan = $selection->pull();
        }
    }

    public function currentTier(): ?string
    {
        return Auth::check() ? SubscriptionGating::getOwnerTier(Auth::user()) : null;
    }

    public function shouldShowCurrentPlanBadge(): bool
    {
        return ! (Auth::check() && Auth::user()->is_admin);
    }
}; ?>

<div class="flex min-h-screen flex-col bg-white"
    @if ($resumePlan)
        x-data x-init="$nextTick(() => $dispatch('open-subscription-modal', { tier: @js($resumePlan['tier']), cycle: @js($resumePlan['cycle']) }))"
    @endif
>
    <livewire:navigation />

    <main class="grow">
        <section class="border-b border-amber-900/10 bg-brand-50 px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
            <div class="mx-auto max-w-3xl text-center">
                <span class="mb-3 inline-flex items-center rounded-full border border-amber-500/20 bg-amber-500/10 px-3 py-1 text-xs font-bold text-amber-600">
                    <i class="fa-solid fa-bolt mr-1.5"></i> Grow Your Reach
                </span>
                <h1 class="mb-4 font-serif text-4xl font-bold text-slate-900 sm:text-5xl">Listing Plans & Pricing</h1>
                <p class="text-sm leading-relaxed text-slate-600 sm:text-base">
                    Choose the plan that fits your business. Upgrade anytime to unlock more visibility and branding tools.
                </p>
                <p class="mt-4 text-sm text-slate-600">
                    Paid plans require a verified listing and renew until canceled.
                    <a wire:navigate href="{{ route('listing-disclosure') }}" class="font-semibold text-amber-700 underline hover:text-amber-600">Read the listing and subscription disclosure</a>.
                </p>
                <p class="mt-2 text-sm text-slate-600">Eligible accounts can try one paid plan free for 30 days, with no card required.</p>
            </div>
        </section>

        <section class="bg-white px-4 py-10 sm:px-6 sm:py-16 lg:px-8">
            <div class="mx-auto grid max-w-7xl grid-cols-1 gap-6 md:grid-cols-3">
                @foreach ($plans as $plan)
                    <article class="relative flex flex-col justify-between rounded-2xl border-2 p-6 transition {{ ($plan['popular'] ?? false) ? 'border-amber-500 bg-amber-50/40 shadow-xl ring-2 ring-amber-500/20' : 'border-slate-200 hover:border-amber-300' }}">
                        @if ($this->shouldShowCurrentPlanBadge() && $this->currentTier() === $plan['key'])
                            <div class="absolute -bottom-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-emerald-600 px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider text-white shadow" data-current-plan-badge>Current plan</div>
                        @endif

                        @if ($plan['popular'] ?? false)
                            <div class="most-popular-badge absolute -top-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider shadow-md">
                                Most Popular
                            </div>
                        @endif

                        <div>
                            <h2 class="mb-1 text-lg font-bold text-slate-900">{{ $plan['name'] }}</h2>
                            <p class="mb-5 text-xs text-slate-500">{{ $plan['description'] }}</p>
                            <div class="mb-5">
                                @if ($plan['key'] === 'free')
                                    <span class="text-4xl font-bold text-slate-900">Free</span>
                                @else
                                    <span class="text-4xl font-bold text-slate-900">${{ $plan['monthly'] }}</span>
                                    <span class="text-xs text-slate-500">/month</span>
                                    <span class="mt-1 block text-xs text-slate-400">or ${{ $plan['annual'] }}/year</span>
                                    <span class="mt-1 block text-xs font-semibold text-emerald-700">
                                        Save ${{ number_format(((int) round((float) $plan['monthly'] * 100) * 12 - (int) round((float) $plan['annual'] * 100)) / 100, 2) }} per year compared with monthly billing at displayed rates.
                                    </span>
                                    <span class="mt-1 block text-xs text-slate-500">Your final price is shown at checkout.</span>
                                @endif
                            </div>
                            <ul class="mb-8 space-y-3 text-xs text-slate-600">
                                @foreach ($plan['features'] as $feature)
                                    <li class="flex items-start gap-2">
                                        <i class="fa-solid fa-check mt-0.5 text-amber-500"></i>
                                        <span>{{ $feature }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            @if ($plan['key'] === 'pro')
                                <div class="mb-6 rounded-xl border border-amber-200 bg-white p-3 text-xs text-slate-600">
                                    <p class="font-bold text-slate-700">Example listing treatment</p>
                                    <p class="mt-2"><span class="rounded bg-amber-400 px-2 py-1 font-bold text-slate-950">Featured</span> Your business</p>
                                    <p class="mt-2">Pro listings receive priority placement; position varies with search results.</p>
                                </div>
                            @endif
                        </div>

                        <button
                            x-data
                            @click="$dispatch('open-subscription-modal', { tier: '{{ $plan['key'] }}' })"
                            class="w-full rounded-xl py-3 text-sm font-bold transition {{ ($plan['popular'] ?? false) ? 'bg-amber-600 text-white shadow-lg shadow-amber-900/20 hover:bg-amber-500' : 'bg-slate-900 text-white hover:bg-slate-800' }}"
                        >
                            {{ $this->currentTier() === $plan['key'] ? 'Manage '.$plan['name'].' (current)' : 'Choose '.$plan['name'] }}
                        </button>
                        @if ($plan['key'] !== 'free')
                            <p class="mt-3 text-center text-[11px] leading-relaxed text-slate-500">
                                Cancel anytime. Renewal stops at the end of the current billing period.
                            </p>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>
    </main>

    <x-footer />

    <livewire:auth-modal />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
</div>
