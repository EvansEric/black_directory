<?php

use App\Models\Business;
use App\Models\User;
use App\Services\BusinessSubscriptionManager;
use App\Services\PaidTrialService;
use App\Services\PendingPlanSelection;
use App\Services\SubscriptionGating;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\On;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\HttpException;

new class extends Component
{
    public ?int $businessId = null;
    public ?Business $business = null;
    public string $selectedTier = 'free';
    public string $billingCycle = 'monthly';

    public function canSelectPaidPlan(): bool
    {
        $user = Auth::user();

        if (! $user) {
            return false;
        }

        return $this->businessId
            ? $user->businesses()->whereKey($this->businessId)->where('is_verified', true)->exists()
            : SubscriptionGating::canPurchasePaidPlan($user);
    }

    #[On('open-subscription-modal')]
    public function openSubscriptionModal(?int $businessId = null, ?string $tier = null, ?string $cycle = null): void
    {
        $requestedBusiness = $businessId ? Business::findOrFail($businessId) : null;

        if ($requestedBusiness && $requestedBusiness->user_id !== Auth::id()) {
            abort(403, 'Unauthorized to manage subscription for this listing.');
        }

        if (! Auth::check() && in_array($tier, ['standard', 'pro'], true)) {
            $this->selectedTier = $tier;
            $this->billingCycle = in_array($cycle, ['monthly', 'annual'], true) ? $cycle : 'monthly';
            $this->requireAccount();

            return;
        }

        $this->resetErrorBag('plan');
        $this->businessId = null;
        $this->business = null;
        $this->selectedTier = 'free';
        $this->billingCycle = in_array($cycle, ['monthly', 'annual'], true) ? $cycle : 'monthly';

        if ($businessId) {
            $this->businessId = $businessId;
            $this->business = $requestedBusiness;
            if ($this->business && in_array($this->business->subscription_tier, ['standard', 'pro'], true)) {
                $this->billingCycle = $this->business->billing_cycle ?? 'monthly';
            }
        } elseif (Auth::check()) {
            $userBusiness = SubscriptionGating::getOwnerPlanBusiness(Auth::user())
                ?? Auth::user()->businesses()->where('is_verified', true)->first();
            if ($userBusiness) {
                $this->businessId = $userBusiness->id;
                $this->business = $userBusiness;
            }
        }

        if ($tier && in_array($tier, ['free', 'standard', 'pro'], true)
            && ($tier === 'free' || $this->canSelectPaidPlan())) {
            $this->selectedTier = $tier;
        } elseif (! $tier && $this->business && $this->canSelectPaidPlan()
            && in_array($this->business->subscription_tier, ['standard', 'pro'], true)) {
            $this->selectedTier = $this->business->subscription_tier;
        }

        // Open on the plan the visitor is already on, unless a specific plan was requested.
        if (! $tier && ! $businessId && ($current = $this->currentTier()) && $current !== SubscriptionGating::TIER_FREE) {
            $this->selectedTier = in_array($current, ['standard', 'pro'], true) ? $current : $this->selectedTier;
            $this->billingCycle = $this->business?->billing_cycle ?? $this->billingCycle;
        }

        $this->dispatch('show-subscription-modal');
    }

    #[On('business-updated')]
    #[On('plan-updated')]
    public function refreshPlan(): void
    {
        $this->business = $this->businessId ? Business::find($this->businessId) : null;

        if (! $this->canSelectPaidPlan()) {
            $this->selectedTier = SubscriptionGating::TIER_FREE;

            return;
        }

        if (Auth::check() && ($current = $this->currentTier()) && in_array($current, ['standard', 'pro'], true)) {
            $this->selectedTier = $current;
            $this->billingCycle = $this->business?->billing_cycle ?? $this->billingCycle;
        }
    }

    /** The plan the selected listing (or the owner's best listing) is on, or null for guests. */
    public function currentTier(): ?string
    {
        if ($this->business) {
            return SubscriptionGating::getEffectiveTier($this->business);
        }

        return Auth::check() ? SubscriptionGating::getOwnerTier(Auth::user()) : null;
    }

    /** Whether to display the current plan badge (hidden for admins). */
    public function shouldShowCurrentPlanBadge(): bool
    {
        return ! (Auth::check() && Auth::user()->is_admin);
    }

    /** Time left on the paid plan that stays active after choosing Free. */
    public function downgradeNotice(): ?string
    {
        $business = $this->business;

        if ($this->selectedTier !== SubscriptionGating::TIER_FREE) {
            return null;
        }

        if ($business?->subscription_status === 'local_trial' && $business->subscription_ends_at?->isFuture()) {
            return 'Selecting Free ends your trial immediately. The trial cannot be restarted.';
        }

        if ($business) {
            $tier = SubscriptionGating::getEffectiveTier($business);
            $ends = $business->subscription_ends_at;
        } elseif (Auth::check() && ($tier = SubscriptionGating::pendingTier(Auth::user())) !== null) {
            $ends = Auth::user()->pending_plan_ends_at;

            if ($ends === null) {
                return 'Your '.SubscriptionGating::TIERS[$tier]['name'].' plan stays active until the end of the period you paid for, then switches to Free.';
            }
        } else {
            return null;
        }

        if ($tier === SubscriptionGating::TIER_FREE || ! $ends || ! $ends->isFuture()) {
            return null;
        }

        $name = SubscriptionGating::TIERS[$tier]['name'];
        $days = (int) ceil($ends->diffInDays(now(), true));
        $left = $days < 1 ? 'less than a day' : $days.' '.($days === 1 ? 'day' : 'days');

        return "Your {$name} plan stays active for {$left} (until {$ends->format('M j, Y')}), then switches to Free.";
    }

    public function isCurrentSelection(): bool
    {
        if ($this->business?->subscription_status === 'local_trial'
            && $this->business->subscription_ends_at?->isFuture()
            && $this->selectedTier !== SubscriptionGating::TIER_FREE) {
            return false;
        }

        if (! $this->business && Auth::check() && ! Auth::user()->businesses()->exists()) {
            return false;
        }

        if ($this->currentTier() !== $this->selectedTier) {
            return false;
        }

        return $this->selectedTier === SubscriptionGating::TIER_FREE
            || ! $this->business
            || $this->business->billing_cycle === $this->billingCycle;
    }

    /**
     * Users without a listing must create one before starting a paid plan.
     */
    private function checkoutWithoutListing(BusinessSubscriptionManager $subscriptions): mixed
    {
        $this->validate([
            'selectedTier' => ['required', 'in:free,standard,pro'],
            'billingCycle' => ['required', 'in:monthly,annual'],
        ]);

        $user = Auth::user();

        if ($this->selectedTier === SubscriptionGating::TIER_FREE && SubscriptionGating::pendingTier($user) !== null) {
            return $this->downgradePendingPlan($subscriptions, $user);
        }

        if ($this->selectedTier === SubscriptionGating::TIER_FREE || filled($user->pending_stripe_session_id)) {
            $this->dispatch('close-subscription-modal');
            $this->dispatch('open-add-modal');

            return null;
        }

        $this->addError('plan', 'Create your business listing and wait for verification before starting a paid plan.');

        return null;
    }

    private function downgradePendingPlan(BusinessSubscriptionManager $subscriptions, User $user): mixed
    {
        if ($user->pending_plan_ends_at === null && ! $subscriptions->cancelPendingPlan($user)) {
            return null;
        }

        Session::flash('status', $this->downgradeNotice() ?? 'Your plan will switch to Free at the end of the paid period.');
        $this->redirect('/');

        return null;
    }

    public function selectTier(string $tier): void
    {
        if (in_array($tier, ['standard', 'pro'], true) && ! $this->canSelectPaidPlan()) {
            $this->addError('plan', 'Create a Free business listing and wait for verification before choosing a paid plan.');

            return;
        }

        if (in_array($tier, ['free', 'standard', 'pro'], true)) {
            $this->selectedTier = $tier;
            $this->resetErrorBag('plan');
        }
    }

    public function selectCycle(string $cycle): void
    {
        $this->billingCycle = $cycle;
    }

    public function canStartTrial(): bool
    {
        return Auth::check()
            && $this->business !== null
            && in_array($this->selectedTier, [SubscriptionGating::TIER_STANDARD, SubscriptionGating::TIER_PRO], true)
            && app(PaidTrialService::class)->isEligible(Auth::user(), $this->business);
    }

    public function startTrial(PaidTrialService $trials): void
    {
        $this->validate(['selectedTier' => ['required', 'in:standard,pro']]);
        abort_unless(Auth::check(), 403);
        $business = Business::query()->findOrFail($this->businessId);

        try {
            $business = $trials->start(Auth::user(), $business, $this->selectedTier);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) {
                throw $exception;
            }

            $this->addError('plan', $exception->getMessage());

            return;
        }

        Session::flash('status', 'Your free trial is active until '.$business->subscription_ends_at->format('M j, Y').'. No payment method is required.');
        $this->redirect(route('profile'));
    }

    public function cancelPendingCheckout(BusinessSubscriptionManager $subscriptions): void
    {
        abort_unless(Auth::check(), 403);

        try {
            $subscriptions->cancelPendingCheckout(Auth::user());
        } catch (HttpException $exception) {
            if (! in_array($exception->getStatusCode(), [409, 502], true)) {
                throw $exception;
            }

            $this->addError('plan', $exception->getMessage());

            return;
        }

        Session::flash('status', 'Your pending checkout has been canceled.');
        $this->redirect(route('profile'));
    }

    public function checkout(BusinessSubscriptionManager $subscriptions): mixed
    {
        if ($this->selectedTier !== SubscriptionGating::TIER_FREE && ! $this->canSelectPaidPlan()) {
            $this->addError('plan', 'Create a Free business listing and wait for verification before choosing a paid plan.');

            return null;
        }

        if (! Auth::check()) {
            $this->validate([
                'selectedTier' => ['required', 'in:free,standard,pro'],
                'billingCycle' => ['required', 'in:monthly,annual'],
            ]);
            $this->requireAccount();

            return null;
        }

        if (! $this->businessId) {
            return $this->checkoutWithoutListing($subscriptions);
        }

        $this->validate([
            'selectedTier' => ['required', 'in:free,standard,pro'],
            'billingCycle' => ['required', 'in:monthly,annual'],
        ]);

        $business = Business::query()->findOrFail($this->businessId);
        abort_unless(Auth::id() === $business->user_id, 403, 'Unauthorized to manage subscription for this listing.');

        if ($this->business?->is($business) && $this->isCurrentSelection()) {
            return null;
        }

        if ($this->selectedTier === SubscriptionGating::TIER_FREE) {
            $notice = $this->downgradeNotice();
            try {
                $subscriptions->selectFreePlan($business);
            } catch (HttpException $exception) {
                if ($exception->getStatusCode() !== 409) {
                    throw $exception;
                }

                $this->addError('plan', $exception->getMessage());

                return null;
            }

            if ($notice) {
                // The status banner is rendered on a full page load.
                Session::flash('status', $notice);
                $this->redirect('/');

                return null;
            }

            $this->dispatch('business-updated');
            $this->dispatch('close-subscription-modal');

            return null;
        }

        if (! $business->is_verified) {
            $this->addError('plan', 'This business must be verified before starting a paid plan.');

            return null;
        }

        try {
            $checkout = $subscriptions->createCheckout($business, $this->selectedTier, $this->billingCycle);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) {
                throw $exception;
            }

            $this->addError('plan', $exception->getMessage());

            return null;
        }

        return redirect()->away($checkout['url'], 303);
    }

    private function requireAccount(): void
    {
        if (in_array($this->selectedTier, ['standard', 'pro'], true)) {
            app(PendingPlanSelection::class)->remember($this->selectedTier, $this->billingCycle);
        } else {
            app(PendingPlanSelection::class)->forget();
        }

        $this->dispatch('close-subscription-modal');
        $this->dispatch('open-auth-modal');
    }
}; ?>

<div
    x-data="{ open: false }"
    x-on:show-subscription-modal.window="open = true"
    x-on:close-subscription-modal.window="open = false"
    x-show="open"
    x-transition:enter="transition ease-out duration-300"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-200"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-start justify-center p-4 overflow-y-auto"
    style="display: none;"
    @keydown.escape.window="open = false"
>
    @php($canSelectPaidPlan = $this->canSelectPaidPlan())
    <div @click.away="open = false" data-plan-dialog class="my-auto bg-white rounded-3xl max-w-3xl w-full p-6 sm:p-8 shadow-2xl relative">
        <button @click="open = false" class="absolute top-6 right-6 text-slate-400 hover:text-slate-600">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>

        <div class="text-center max-w-xl mx-auto mb-8">
            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-amber-500/10 text-amber-600 border border-amber-500/20 mb-3">
                <i class="fa-solid fa-bolt mr-1.5"></i> Supercharge Your Listing Visibility
            </span>
            <h3 class="font-serif text-3xl font-bold text-slate-900">Choose Your Listing Plan</h3>
            <p class="text-slate-500 text-xs sm:text-sm mt-1">Upgrade your business listing to unlock premium exposure and custom branding.</p>
            @if (! $canSelectPaidPlan)
                <p class="mt-3 text-sm font-semibold text-amber-700" id="paid-plan-requirement">Start with a Free business listing. Paid plans are available after your business is verified.</p>
            @endif
        </div>

        {{-- Billing Cycle Toggle --}}
        @if ($selectedTier !== 'free')
        <div class="flex justify-center mb-8">
            <div class="bg-slate-100 p-1 rounded-xl flex items-center space-x-1 border border-slate-200">
                <button
                    wire:click="selectCycle('monthly')"
                    type="button"
                    class="px-4 py-2 text-xs font-bold rounded-lg transition {{ $billingCycle === 'monthly' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-700' }}"
                >
                    Monthly Billing
                </button>
                <button
                    wire:click="selectCycle('annual')"
                    type="button"
                    class="px-4 py-2 text-xs font-bold rounded-lg transition flex items-center gap-1.5 {{ $billingCycle === 'annual' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-700' }}"
                >
                    <span>Annual Billing</span>
                    <span class="bg-emerald-500 text-white text-[10px] px-1.5 py-0.5 rounded font-extrabold uppercase">Save 20%</span>
                </button>
            </div>
        </div>
        @endif

        {{-- Pricing Cards Grid --}}
        <div data-plan-options class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            {{-- Free Tier --}}
            <div
                class="rounded-2xl p-6 border-2 transition cursor-pointer flex flex-col justify-between relative {{ $selectedTier === 'free' ? 'border-amber-500 bg-amber-50/30 shadow-lg' : 'border-slate-200 hover:border-slate-300' }}"
            >
                <button type="button" wire:click="selectTier('free')" data-plan-tier="free" aria-label="Select Free plan" class="absolute inset-0 z-10 rounded-2xl"></button>
                @if ($this->shouldShowCurrentPlanBadge() && $this->currentTier() === 'free')
                    <span class="absolute -bottom-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-emerald-600 px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider text-white shadow" data-current-plan-badge>Current plan</span>
                @endif
                <div>
                    <h4 class="font-bold text-slate-900 text-base mb-1">Free</h4>
                    <p class="text-xs text-slate-500 mb-4">Get your business listed in the directory at no cost.</p>
                    <div class="mb-4">
                        <span class="text-3xl font-bold text-slate-900">Free</span>
                    </div>
                    <ul class="space-y-2.5 text-xs text-slate-600 mb-6">
                        <li class="flex items-center gap-2"><i class="fa-solid fa-check text-amber-500 text-xs"></i><span>1 Business Listing</span></li>
                        <li class="flex items-center gap-2"><i class="fa-solid fa-check text-amber-500 text-xs"></i><span>Business Profile & Directory Placement</span></li>
                        <li class="flex items-center gap-2"><i class="fa-solid fa-check text-amber-500 text-xs"></i><span>Business Contact Information</span></li>
                        <li class="flex items-center gap-2"><i class="fa-solid fa-check text-amber-500 text-xs"></i><span>Logo & Business Image</span></li>
                    </ul>
                </div>
            </div>

            {{-- Standard Tier --}}
            <div
                class="rounded-2xl p-6 border-2 transition flex flex-col justify-between relative {{ ! $canSelectPaidPlan ? 'border-slate-200 opacity-60' : ($selectedTier === 'standard' ? 'border-amber-500 bg-amber-50/30 shadow-lg' : 'border-slate-200 hover:border-slate-300') }}"
            >
                <button type="button" wire:click="selectTier('standard')" data-plan-tier="standard" aria-label="Select Standard plan" @disabled(! $canSelectPaidPlan) @if (! $canSelectPaidPlan) aria-describedby="paid-plan-requirement" @endif class="absolute inset-0 z-10 rounded-2xl disabled:cursor-not-allowed"></button>
                @if ($this->shouldShowCurrentPlanBadge() && $this->currentTier() === 'standard')
                    <span class="absolute -bottom-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-emerald-600 px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider text-white shadow" data-current-plan-badge>Current plan</span>
                @endif
                <div>
                    <h4 class="font-bold text-slate-900 text-base mb-1">Standard</h4>
                    <p class="text-xs text-slate-500 mb-4">Essential custom branding for growing local businesses.</p>

                    <div class="mb-4">
                        <span class="text-3xl font-bold text-slate-900">${{ $billingCycle === 'annual' ? '47.90' : '4.99' }}</span>
                        <span class="text-xs text-slate-500">/{{ $billingCycle === 'annual' ? 'year' : 'month' }}</span>
                    </div>

                    <ul class="space-y-2.5 text-xs text-slate-600 mb-6">
                        <li class="flex items-center gap-2">
                            <i class="fa-solid fa-check text-amber-500 text-xs"></i>
                            <span>Everything in Free Plan</span>
                        </li>
                        <li class="flex items-center gap-2">
                            <i class="fa-solid fa-check text-amber-500 text-xs"></i>
                            <span>Custom Website Link</span>
                        </li>
                        <li class="flex items-center gap-2">
                            <i class="fa-solid fa-check text-amber-500 text-xs"></i>
                            <span>Rich Business Description</span>
                        </li>
                    </ul>
                </div>
            </div>

            {{-- Pro Tier --}}
            <div
                class="rounded-2xl p-6 border-2 transition flex flex-col justify-between relative {{ ! $canSelectPaidPlan ? 'border-slate-200 opacity-60' : ($selectedTier === 'pro' ? 'border-amber-500 bg-amber-50/40 shadow-xl ring-2 ring-amber-500/20' : 'border-slate-200 hover:border-slate-300') }}"
            >
                <button type="button" wire:click="selectTier('pro')" data-plan-tier="pro" aria-label="Select Pro plan" @disabled(! $canSelectPaidPlan) @if (! $canSelectPaidPlan) aria-describedby="paid-plan-requirement" @endif class="absolute inset-0 z-10 rounded-2xl disabled:cursor-not-allowed"></button>
                @if ($this->shouldShowCurrentPlanBadge() && $this->currentTier() === 'pro')
                    <span class="absolute -bottom-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-emerald-600 px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider text-white shadow" data-current-plan-badge>Current plan</span>
                @endif
                <div class="most-popular-badge absolute -top-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider shadow-md">
                    Most Popular
                </div>

                <div>
                    <h4 class="font-bold text-slate-900 text-base mb-1">Pro</h4>
                    <p class="text-xs text-slate-500 mb-4">Priority placement for growing local businesses.</p>

                    <div class="mb-4">
                        <span class="text-3xl font-bold text-slate-900">${{ $billingCycle === 'annual' ? '95.90' : '9.99' }}</span>
                        <span class="text-xs text-slate-500">/{{ $billingCycle === 'annual' ? 'year' : 'month' }}</span>
                    </div>

                    <ul class="space-y-2.5 text-xs text-slate-600 mb-6">
                        <li class="flex items-center gap-2">
                            <i class="fa-solid fa-check text-amber-500 text-xs"></i>
                            <span>Up to 5 Business Listings</span>
                        </li>
                        <li class="flex items-center gap-2 font-semibold text-slate-800">
                            <i class="fa-solid fa-star text-amber-500 text-xs"></i>
                            <span>Priority Search Placement</span>
                        </li>
                        <li class="flex items-center gap-2">
                            <i class="fa-solid fa-chart-line text-amber-500 text-xs" aria-hidden="true"></i>
                            <span>30-Day Business Analytics</span>
                        </li>
                        <li class="flex items-center gap-2">
                            <i class="fa-solid fa-check text-amber-500 text-xs"></i>
                            <span>Featured in Search Results with a Featured Badge</span>
                        </li>
                        <li class="flex items-center gap-2">
                            <i class="fa-solid fa-check text-amber-500 text-xs"></i>
                            <span>All Standard Features</span>
                        </li>
                    </ul>
                </div>
            </div>

        </div>

        <div data-plan-checkout class="pt-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-xs text-slate-500">
                @if ($this->downgradeNotice())
                    <span class="block mb-1 font-semibold text-amber-700" data-downgrade-notice><i class="fa-regular fa-clock mr-1"></i>{{ $this->downgradeNotice() }}</span>
                @endif
                @error('plan')
                    <span class="block mb-1 font-semibold text-red-700" role="alert">{{ $message }}</span>
                @enderror
                @if ($this->canStartTrial())
                    <span class="block mb-1 font-semibold text-emerald-700">Try this plan free for 30 days. No card required; one trial per account. Your plan returns to Free unless you subscribe.</span>
                @elseif ($this->business?->subscription_status === 'local_trial' && $this->business->subscription_ends_at?->isFuture())
                    <span class="block mb-1 font-semibold text-emerald-700">Your trial ends {{ $this->business->subscription_ends_at->format('M j, Y') }}. Subscribe before then to start billing when it ends.</span>
                @endif
                <span>{{ $selectedTier === 'free' ? 'No payment required for the Free plan.' : 'Secure payment powered by Stripe. Pay with card, Apple Pay, Google Pay, or Link. Cancel anytime.' }}</span>
                @if ($selectedTier !== 'free')
                    <span class="mt-1 block">Paid plans require a verified listing and renew on the selected billing cycle until canceled.</span>
                @endif
                <a href="{{ route('listing-disclosure') }}" target="_blank" rel="noopener noreferrer" class="mt-1 inline-block font-semibold text-amber-700 underline hover:text-amber-600">Listing and subscription disclosure</a>
            </div>

            <div class="flex w-full flex-col gap-2 sm:w-auto">
            @if (auth()->check() && filled(auth()->user()->checkout_token))
                <button type="button" wire:click="cancelPendingCheckout" wire:loading.attr="disabled" wire:target="cancelPendingCheckout" class="w-full rounded-xl border border-slate-400 px-8 py-3.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50">
                    Cancel pending checkout
                </button>
            @endif
            @if ($this->canStartTrial())
                <button type="button" wire:click="startTrial" wire:loading.attr="disabled" wire:target="startTrial" class="w-full rounded-xl border border-amber-600 px-8 py-3.5 text-sm font-bold text-amber-700 transition hover:bg-amber-50 disabled:opacity-50">
                    Start 30-day Free Trial
                </button>
            @endif
            <button
                wire:click="checkout"
                type="button"
                class="w-full sm:w-auto px-8 py-3.5 bg-amber-600 hover:bg-amber-500 text-white font-bold rounded-xl text-sm transition shadow-lg shadow-amber-900/20 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:shadow-none"
                wire:loading.attr="disabled" wire:target="checkout"
                @disabled($this->isCurrentSelection() || ($selectedTier !== 'free' && ! $canSelectPaidPlan))
            >
                <span wire:loading.remove wire:target="checkout">{{ $this->isCurrentSelection() ? 'This is your current plan' : ($selectedTier === 'free' ? 'Choose Free Plan' : 'Proceed to Checkout ($'.($selectedTier === 'pro' ? ($billingCycle === 'annual' ? '95.90/yr' : '9.99/mo') : ($billingCycle === 'annual' ? '47.90/yr' : '4.99/mo')).')') }}</span>
                <span wire:loading wire:target="checkout">Preparing Checkout...</span>
            </button>
            </div>
        </div>
    </div>
</div>
