<?php

use App\Models\Business;
use App\Services\BusinessAnalytics;
use App\Services\ListingCompleteness;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts.app')]
#[Title('Business Profile | Noir Directory')]
class extends Component
{
    public function mount(): void
    {
        abort_unless(! Auth::user()->is_admin, 403);
    }

    #[Computed]
    public function businesses()
    {
        return Business::query()
            ->where('user_id', Auth::id())
            ->latest()
            ->get();
    }

    #[Computed]
    public function analyticsPreviews(): array
    {
        return app(BusinessAnalytics::class)->previewProfileViews($this->businesses->modelKeys());
    }

    #[On('business-updated')]
    public function refreshBusinesses(): void
    {
        unset($this->businesses, $this->analyticsPreviews);
    }
};
?>

<div class="flex min-h-screen flex-col bg-slate-50">
    <livewire:navigation />

    @if (session('status'))
        <x-toastr-message :message="session('status')" />
    @endif

    <main class="mx-auto w-full max-w-5xl grow px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <div class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Your profile</p>
                <h1 class="mt-2 font-serif text-3xl font-bold text-slate-900">Manage your businesses</h1>
                <p class="mt-2 text-sm text-slate-600">Add a listing or update the details customers see in the directory.</p>
            </div>
            <button
                type="button"
                x-data
                @click="$dispatch('open-add-modal')"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-amber-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-amber-900/20 transition hover:bg-amber-500"
            >
                <i class="fa-solid fa-plus"></i>
                Add Business
            </button>
        </div>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-5 flex items-center justify-between border-b border-slate-100 pb-4">
                <div>
                    <h2 class="font-bold text-slate-900">Your business listings</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ $this->businesses->count() }} {{ Str::plural('listing', $this->businesses->count()) }}</p>
                </div>
            </div>

            @forelse ($this->businesses as $business)
                @php
                    $completeness = app(ListingCompleteness::class)->evaluate($business);
                    $completenessActions = app(ListingCompleteness::class)->nextActions($business);
                @endphp
                <article
                    wire:key="profile-business-{{ $business->id }}"
                    class="flex flex-col gap-4 border-b border-slate-100 py-5 first:pt-0 last:border-b-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="flex min-w-0 items-start gap-4">
                        <div class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-amber-50 font-bold text-amber-700">
                            @if ($business->canAccessLogo() && $business->image)
                                <img src="{{ $business->imageUrl() }}" alt="" class="h-full w-full object-cover">
                            @else
                                {{ strtoupper(substr($business->name, 0, 1)) }}
                            @endif
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="truncate font-bold text-slate-900">{{ $business->name }}</h3>
                                <span class="rounded-full px-2.5 py-1 text-[10px] font-bold {{ $business->is_verified ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">
                                    {{ $business->verificationExpired() ? 'Re-verification due' : ($business->is_verified ? 'Verified' : 'Pending verification') }}
                                </span>
                            </div>
                            <p class="mt-1 text-sm text-slate-500">{{ $business->category }} &middot; {{ $business->location }}</p>
                            @if ($business->verificationExpired())
                                <p class="mt-2 text-xs font-semibold text-amber-800">Your verification has expired. Your listing remains active.</p>
                                @if ($business->reverification_requested_at)
                                    <p class="mt-1 text-xs text-slate-600">Re-verification requested.</p>
                                @else
                                    <form method="POST" action="{{ route('businesses.reverification', $business) }}" class="mt-1">
                                        @csrf
                                        <button type="submit" class="text-xs font-bold text-amber-700 underline">Request re-verification</button>
                                    </form>
                                @endif
                            @endif
                            <p class="mt-1 text-xs font-semibold text-slate-500">
                                {{ \App\Services\SubscriptionGating::TIERS[\App\Services\SubscriptionGating::getEffectiveTier($business)]['name'] }} plan
                            </p>
                            <div class="mt-2">
                                <div class="flex items-center justify-between text-[11px] font-semibold text-slate-500">
                                    <span>Listing completeness</span>
                                    <span>{{ $completeness['score'] }}%</span>
                                </div>
                                <div class="mt-1 h-1.5 w-48 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-full rounded-full bg-amber-500" style="width: {{ $completeness['score'] }}%"></div>
                                </div>
                                @if ($completenessActions)
                                    <div class="mt-2 flex flex-wrap gap-1.5" aria-label="Suggested listing improvements">
                                        @foreach ($completenessActions as $action)
                                            <button
                                                type="button"
                                                x-data
                                                @click="$dispatch('edit-business', { businessId: {{ $business->id }} })"
                                                class="rounded-full border border-amber-200 bg-amber-50 px-2 py-1 text-[10px] font-bold text-amber-800 transition hover:border-amber-400 hover:bg-amber-100"
                                                data-completeness-action="{{ $action['field'] }}"
                                            >
                                                {{ $action['label'] }}
                                            </button>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="mt-2 text-[11px] font-bold text-emerald-700">Your listing is complete.</p>
                                @endif
                            </div>
                            @if ($business->isPubliclyVisible() && ! \App\Services\SubscriptionGating::canAccessAnalytics($business))
                                <div class="mt-3 rounded-xl bg-slate-50 p-3 text-xs text-slate-600">
                                    <p class="font-bold text-slate-800">Analytics preview: {{ number_format($this->analyticsPreviews[$business->id] ?? 0) }} profile views in the last 30 days</p>
                                    <p class="mt-1">Only visitors who allow analytics are counted. Earlier activity is not backfilled.</p>
                                    @if ($business->is_verified)
                                        <button type="button" x-data @click="$dispatch('open-subscription-modal', { tier: 'pro', businessId: {{ $business->id }} })" class="mt-2 font-bold text-amber-700 hover:underline">Explore Pro analytics</button>
                                    @endif
                                </div>
                            @endif
                            @if ($business->subscription_status === 'local_trial' && $business->subscription_ends_at?->isFuture())
                                <p class="mt-1 text-xs text-slate-500">Free trial ends {{ $business->subscription_ends_at->format('M j, Y') }}. Subscribe to keep paid features.</p>
                            @endif
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap gap-2">
                        @if (\App\Services\SubscriptionGating::canAccessAnalytics($business))
                            <a wire:navigate href="{{ route('businesses.analytics', $business) }}"
                               class="inline-flex items-center justify-center gap-2 rounded-xl border border-amber-300 bg-amber-50 px-4 py-2.5 text-sm font-bold text-amber-800 transition hover:bg-amber-100">
                                <i class="fa-solid fa-chart-line" aria-hidden="true"></i>
                                View Analytics
                            </a>
                        @endif
                        @if ($business->canAccessCustomPage())
                            <a wire:navigate href="{{ route('businesses.custom-page.edit', $business) }}"
                               class="inline-flex items-center justify-center gap-2 rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-amber-500">
                                <i class="fa-solid fa-wand-magic-sparkles"></i>
                                Edit Custom Page
                            </a>
                        @endif
                        <button
                            type="button"
                            x-data
                            @click="$dispatch('edit-business', { businessId: {{ $business->id }} })"
                            class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:border-amber-400 hover:bg-amber-50 hover:text-amber-800"
                        >
                            <i class="fa-solid fa-pen"></i>
                            Edit Business
                        </button>
                    </div>
                </article>
            @empty
                <div class="py-12 text-center">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-amber-50 text-amber-600">
                        <i class="fa-solid fa-store text-xl"></i>
                    </div>
                    <h3 class="mt-4 font-bold text-slate-900">No businesses yet</h3>
                    <p class="mx-auto mt-2 max-w-sm text-sm text-slate-500">Add your first business listing. It will start on the Free plan and remain pending until verification.</p>
                    <button
                        type="button"
                        x-data
                        @click="$dispatch('open-add-modal')"
                        class="mt-5 rounded-xl bg-amber-600 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-amber-500"
                    >
                        Add Your Business
                    </button>
                </div>
            @endforelse
        </section>

        @foreach ($this->businesses as $business)
            @if ($business->is_claimed && $business->is_verified && ! $business->verificationExpired())
                @php
                    $profileUrl = route('businesses.show', $business);
                    $badgeSnippet = '<a href="'.e($profileUrl).'" style="display:inline-block;padding:10px 14px;border:1px solid #d97706;border-radius:8px;color:#92400e;background:#fffbeb;font-family:sans-serif;font-weight:bold;text-decoration:none">Verified on Noir Directory</a>';
                @endphp
                <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" x-data="{ copied: false, error: false }">
                    <h2 class="font-bold text-slate-900">Promote Your Listing</h2>
                    <p class="mt-1 text-sm text-slate-600">Share {{ $business->name }} with your community.</p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <button type="button" @click="if (!navigator.clipboard) { error = true; copied = false } else { navigator.clipboard.writeText(@js($profileUrl)).then(() => { copied = true; error = false }).catch(() => { error = true; copied = false }) }" class="rounded-xl bg-amber-600 px-4 py-2 text-sm font-bold text-white hover:bg-amber-500">Copy Profile Link</button>
                        <a href="{{ route('businesses.promo-qr', $business) }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700 hover:bg-amber-50">Download Profile QR Code</a>
                    </div>
                    <p x-show="copied" x-cloak role="status" class="mt-2 text-xs text-emerald-700">Profile link copied.</p>
                    <p x-show="error" x-cloak role="alert" class="mt-2 text-xs text-red-700">Could not copy. Select the profile link below instead.</p>
                    <p class="mt-3 break-all text-xs text-slate-600">{{ $profileUrl }}</p>
                    <label for="badge-{{ $business->id }}" class="mt-4 block text-xs font-semibold text-slate-700">Verified badge HTML</label>
                    <textarea id="badge-{{ $business->id }}" readonly rows="2" class="mt-1 w-full rounded-xl border border-slate-300 p-3 text-xs">{{ $badgeSnippet }}</textarea>
                </section>
            @endif
        @endforeach
    </main>

    <x-footer />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
    <livewire:auth-modal />
</div>
