<?php

use App\Models\Business;
use App\Services\BusinessAnalytics;
use App\Services\GoogleMapsEmbed;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public ?Business $business = null;

    #[On('open-business-details')]
    public function open(int $businessId, BusinessAnalytics $analytics): void
    {
        $this->business = Business::query()->visibleTo(Auth::user())->findOrFail($businessId);
        $analytics->record($this->business, 'profile_views', request());

        $this->dispatch('show-business-details');
    }

    public function close(): void
    {
        $this->business = null;
    }

    public function mapUrl(GoogleMapsEmbed $maps): ?string
    {
        return $this->business ? $maps->embedUrl($this->business) : null;
    }

    public function directionsUrl(GoogleMapsEmbed $maps): ?string
    {
        return $this->business ? $maps->directionsUrl($this->business) : null;
    }
}; ?>

<div
    x-data="{ open: false }"
    x-on:show-business-details.window="open = true"
    x-on:open-auth-modal.window="if (open) { open = false; $wire.close() }"
    x-show="open"
    x-transition.opacity
    class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 p-4 backdrop-blur-sm md:items-center"
    style="display: none;"
    @keydown.escape.window="open = false; $wire.close()"
>
    @if ($business)
        <div
            @click.away="open = false; $wire.close()"
            role="dialog"
            aria-modal="true"
            aria-label="{{ $business->name }} details"
            data-business-analytics="{{ route('businesses.engagement', $business) }}"
            data-business-website="{{ $business->websiteLink() === $business->website ? $business->website : '' }}"
            class="relative flex h-[calc(100dvh-2rem)] w-full max-w-6xl flex-col overflow-hidden rounded-3xl bg-white shadow-2xl"
        >
            <button
                type="button"
                @click="open = false; $wire.close()"
                class="absolute right-4 top-4 z-10 flex h-9 w-9 items-center justify-center rounded-full bg-white/90 text-slate-600 shadow hover:text-slate-900"
                aria-label="Close"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

            <div class="grid min-h-0 flex-1 grid-cols-1 overflow-y-auto lg:grid-cols-[3fr_2fr]">
                <div class="flex min-w-0 flex-col gap-4 p-6 sm:p-8">
                    @if ($foodPhotos = $business->availableFoodPhotos())
                        <div class="grid grid-cols-2 gap-2" data-food-photo-gallery>
                            @foreach ($foodPhotos as $index => $photo)
                                <img
                                    src="{{ asset('storage/'.$photo) }}"
                                    alt="{{ $business->name }} food photo {{ $index + 1 }}"
                                    class="{{ $index === 0 && count($foodPhotos) % 2 ? 'col-span-2' : '' }} h-36 w-full rounded-xl object-cover"
                                    loading="lazy"
                                >
                            @endforeach
                        </div>
                    @endif

                    <div>
                        <span class="mb-2 inline-flex rounded-lg bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-amber-400">{{ $business->category }}</span>
                        <h3 class="font-serif text-2xl font-bold text-slate-900">{{ $business->name }}</h3>
                        @php $reviewCount = $business->reviews()->count(); @endphp
                        <div class="mt-1 flex items-center gap-1 text-xs font-bold text-amber-800">
                            <x-review-stars :rating="$reviewCount > 0 ? $business->reviews()->avg('rating') : null" :count="$reviewCount" />
                            @if ($reviewCount > 0)
                                <span>{{ number_format($business->reviews()->avg('rating'), 1) }} ({{ $reviewCount }} {{ $reviewCount === 1 ? 'review' : 'reviews' }})</span>
                            @else
                                <span>No reviews</span>
                            @endif
                        </div>
                        @if ($reviewCount > 0)<p class="mt-1 text-xs text-slate-500">May include receipt-checked reviews</p>@endif
                    </div>

                    @if ($business->description)
                        @if ($business->has_rich_description && $business->canAccessDescription())
                            <div class="rich-description text-sm leading-relaxed text-slate-600" data-rich-description>{!! app(\App\Services\BusinessDescription::class)->formatted($business) !!}</div>
                        @else
                            <p class="whitespace-pre-line text-sm leading-relaxed text-slate-600">{{ app(\App\Services\BusinessDescription::class)->plainText($business) }}</p>
                        @endif
                    @endif

                    <x-business-videos :business="$business" />

                    @if ($business->hasAvailablePerk())
                        <div class="rounded-xl bg-emerald-50 p-4 text-sm">
                            <p class="font-bold text-emerald-800">Member Perk: {{ $business->perk_title }}</p>
                            @if (filled($business->perk_description)) <p class="mt-1 whitespace-pre-line text-slate-700">{{ $business->perk_description }}</p> @endif
                        </div>
                    @endif
                    @if (! $business->is_claimed)
                        <a wire:navigate href="{{ route('businesses.show', $business) }}" class="text-sm font-semibold text-amber-700 hover:underline">View or claim this profile</a>
                    @endif

                    <ul class="space-y-2 text-sm text-slate-600">
                        <li class="flex items-start gap-2">
                            <i class="fa-solid fa-location-dot mt-1 text-amber-600"></i>
                            <span>{{ collect([$business->streetAddress(), $business->location, $business->zip])->filter()->implode(', ') }}</span>
                        </li>
                        @if ($business->free_parking !== null && $business->category === 'Dining & Food')
                            <li class="flex items-center gap-2">
                                <i class="fa-solid fa-square-parking text-amber-600"></i>
                                <span>{{ $business->free_parking ? 'Free parking available' : 'No free parking' }}</span>
                            </li>
                        @endif
                        @if ($business->category === 'Insurance' && filled($business->insurance_types))
                            <li class="flex items-start gap-2" data-insurance-types>
                                <i class="fa-solid fa-shield-halved mt-1 text-amber-600"></i>
                                <span>{{ collect($business->insurance_types)->map(fn ($type) => \App\Models\Business::INSURANCE_TYPES[$type] ?? null)->filter()->implode(', ') }} insurance</span>
                            </li>
                        @endif
                        @if ($business->phone)
                            <li class="flex items-center gap-2">
                                <i class="fa-solid fa-phone text-amber-600"></i>
                                <a href="tel:{{ $business->phone }}" class="hover:underline">{{ $business->phone }}</a>
                            </li>
                        @endif
                        @if ($business->websiteLink())
                            <li class="flex items-center gap-2">
                                <i class="fa-solid fa-globe text-amber-600"></i>
                                <a href="{{ $business->websiteLink() }}" target="_blank" rel="noopener noreferrer" class="hover:underline">Visit Website</a>
                            </li>
                        @endif
                    </ul>

                    @if ($socialLinks = $business->availableSocialLinks())
                        <div class="flex flex-wrap gap-3" data-social-links>
                            @foreach ($socialLinks as $label => $link)
                                <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $label }}"
                                   class="inline-flex items-center gap-1.5 text-sm font-semibold text-amber-700 hover:text-amber-600">
                                    <i class="{{ $link['icon'] }}"></i>{{ $label }}
                                </a>
                            @endforeach
                        </div>
                    @endif

                    @if (! empty($business->tags))
                        <div class="flex flex-wrap gap-1">
                            @foreach ($business->tags as $tag)
                                <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">#{{ $tag }}</span>
                            @endforeach
                        </div>
                    @endif

                    <div class="border-t border-slate-200 pt-4">
                        <h4 class="text-sm font-bold text-slate-900">Customer reviews</h4>
                        <x-review-action :business="$business" />
                        @forelse ($business->reviews()->with('user')->latest()->limit(5)->get() as $review)
                            <div class="mt-3 text-xs text-slate-600">
                                <p class="font-semibold text-slate-900">{{ $review->user->name }} &middot; {{ $review->rating }}/5</p>
                                @if ($review->comment)<p class="mt-1 whitespace-pre-line">{{ $review->comment }}</p>@endif
                            </div>
                        @empty
                            <p class="mt-2 text-xs text-slate-500">No reviews yet.</p>
                        @endforelse
                        @if ($reviewCount > 5)
                            <a wire:navigate href="{{ route('reviews.index', $business) }}" class="mt-3 block text-xs font-bold text-amber-700 hover:underline">See all reviews</a>
                        @endif
                    </div>

                    <div class="mt-auto flex flex-wrap gap-2 pt-2">
                        <a
                            href="{{ $this->directionsUrl(app(GoogleMapsEmbed::class)) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3 py-2 text-xs font-bold text-white hover:bg-slate-800"
                        >
                            <i class="fa-solid fa-diamond-turn-right"></i> Open in Google Maps
                        </a>
                    </div>
                </div>

                <div class="h-72 bg-slate-100 lg:sticky lg:top-0 lg:h-[calc(100dvh-2rem)] lg:min-h-0">
                    <template x-if="$store.cookieConsent.media">
                        <iframe
                            title="Map showing {{ $business->name }}"
                            src="{{ $this->mapUrl(app(GoogleMapsEmbed::class)) }}"
                            class="h-full w-full border-0"
                            loading="lazy"
                            allowfullscreen
                            referrerpolicy="no-referrer-when-downgrade"
                        ></iframe>
                    </template>
                    <x-external-media-consent />
                </div>
            </div>
        </div>
    @endif
</div>
