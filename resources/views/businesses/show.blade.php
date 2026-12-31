@component('layouts.app', ['title' => $business->name.' | Noir Directory'])
    <livewire:navigation />
    <main class="mx-auto w-full max-w-3xl grow px-4 py-10 sm:px-6">
        <nav aria-label="Breadcrumb" class="mb-6 text-sm text-amber-700">
            <a wire:navigate href="{{ route('home') }}" class="hover:underline">Business directory</a>
            <span aria-hidden="true"> / </span>
            <span class="text-slate-600">{{ $business->name }}</span>
        </nav>
        <article class="rounded-2xl border border-slate-200 bg-white p-6 sm:p-8"
            data-business-analytics="{{ route('businesses.engagement', $business) }}"
            data-business-website="{{ $business->websiteLink() === $business->website ? $business->website : '' }}">
            @if (! $business->is_claimed)
                <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-slate-700">
                    Own this business? Claim this free profile to update your hours, photos, and videos.
                    <a wire:navigate href="{{ route('businesses.claim.create', $business) }}" class="font-bold text-amber-700 hover:underline">Claim this profile</a>
                </div>
            @endif
            <p class="text-sm font-semibold text-amber-700">{{ $business->category }}</p>
            <h1 class="mt-2 font-serif text-3xl font-bold text-slate-900">{{ $business->name }}</h1>
            @if ($business->isFeatured())
                <span class="mt-3 inline-flex rounded-lg bg-amber-400 px-2 py-1 text-xs font-bold text-slate-950" data-featured-tag>Featured</span>
            @endif
            <p class="mt-3 text-slate-600">{{ $business->location }}</p>

            @if ($business->is_verified)
                <section class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
                    @if ($business->verificationExpired())
                        <p class="font-bold text-amber-800">Re-verification due</p>
                        <p class="mt-1 text-slate-600">This listing remains visible while its verification is renewed.</p>
                    @else
                        <p class="font-bold text-emerald-700">Verified listing</p>
                        @if ($business->verification_checks)
                            <p class="mt-1 text-slate-600">Checks recorded:
                                {{ collect($business->verification_checks)->map(fn ($check) => \App\Models\Business::VERIFICATION_CHECKS[$check] ?? null)->filter()->implode(', ') }}.
                            </p>
                        @else
                            <p class="mt-1 text-slate-600">The specific checks performed were not recorded.</p>
                        @endif
                    @endif
                </section>
            @endif

            @if ($business->canAccessLogo() && $business->image)
                <img src="{{ $business->imageUrl() }}" alt="{{ $business->name }}" class="mt-6 max-h-80 rounded-xl object-contain">
            @endif

            <h2 class="mt-8 text-xl font-bold text-slate-900">About {{ $business->name }}</h2>
            @if ($business->has_rich_description && $business->canAccessDescription())
                <div class="rich-description mt-3 text-slate-600">{!! app(\App\Services\BusinessDescription::class)->formatted($business) !!}</div>
            @else
                <p class="mt-3 whitespace-pre-line text-slate-600">{{ app(\App\Services\BusinessDescription::class)->plainText($business) }}</p>
            @endif

            <x-business-videos :business="$business" />
            @if ($business->hasAvailablePerk())
                <section class="mt-6 rounded-xl bg-emerald-50 p-4">
                    <h2 class="font-bold text-emerald-800">Member Perk: {{ $business->perk_title }}</h2>
                    @if (filled($business->perk_description)) <p class="mt-1 whitespace-pre-line text-sm text-slate-700">{{ $business->perk_description }}</p> @endif
                </section>
            @endif

            <h2 class="mt-8 text-xl font-bold text-slate-900">Location &amp; contact</h2>
            <address class="mt-3 not-italic text-slate-600">
                {{ collect([$business->streetAddress(), $business->location, $business->zip])->filter()->implode(', ') }}
            </address>
            @if ($business->phone)
                <p class="mt-3"><a href="tel:{{ $business->phone }}" class="font-semibold text-amber-700 hover:underline">{{ $business->phone }}</a></p>
            @endif
            @if ($business->websiteLink())
                <p class="mt-3"><a href="{{ $business->websiteLink() }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-amber-700 hover:underline">Visit website</a></p>
            @endif
            @if ($links = $business->availableSocialLinks())
                <ul class="mt-4 flex flex-wrap gap-4">
                    @foreach ($links as $label => $link)
                        <li><a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-amber-700 hover:underline">{{ $label }}</a></li>
                    @endforeach
                </ul>
            @endif

            @if ($business->canAccessVCard())
                <a wire:navigate href="{{ route('businesses.card', $business) }}" class="mt-8 flex items-center justify-center gap-2 rounded-xl bg-amber-600 px-4 py-3 font-bold text-white hover:bg-amber-500">
                    <i class="fa-solid fa-address-card" aria-hidden="true"></i>
                    View virtual business card
                </a>
            @endif

            <h2 class="mt-8 text-xl font-bold text-slate-900">Customer reviews</h2>
            <div class="mt-3 flex items-center gap-2">
                <x-review-stars :rating="$business->reviews_count > 0 ? $business->reviews_avg_rating : null" :count="$business->reviews_count" />
                @if ($business->reviews_count > 0)
                    <p class="text-slate-600">{{ number_format($business->reviews_avg_rating, 1) }} out of 5 ({{ $business->reviews_count }} {{ $business->reviews_count === 1 ? 'review' : 'reviews' }})</p>
                @else
                    <p class="text-slate-600">No reviews</p>
                @endif
            </div>
            <p class="mt-1 text-xs text-slate-500">Ratings may include receipt-checked reviews; receipt scans do not prove a purchase is genuine.</p>
            @if ($business->is_verified)
                <a wire:navigate href="{{ route('reviews.index', $business) }}" class="mt-3 inline-block font-semibold text-amber-700 hover:underline">Read reviews for {{ $business->name }}</a>
            @endif
            <x-review-action :business="$business" />

            <details class="mt-8 border-t border-slate-100 pt-5">
                <summary class="cursor-pointer text-sm font-semibold text-slate-600">Report incorrect listing information</summary>
                <form method="POST" action="{{ route('businesses.report', $business) }}" class="mt-4 rounded-xl bg-slate-50 p-4">
                    @csrf
                    <label for="report-reason" class="text-xs font-bold text-slate-700">Reason</label>
                    <select id="report-reason" name="reason" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                        <option value="incorrect_information">Incorrect information</option>
                        <option value="closed">Business appears closed</option>
                        <option value="ownership">Ownership concern</option>
                        <option value="duplicate">Duplicate listing</option>
                        <option value="fraud">Possible fraud</option>
                        <option value="other">Other</option>
                    </select>
                    <label for="report-details" class="mt-3 block text-xs font-bold text-slate-700">Details</label>
                    <textarea id="report-details" name="details" maxlength="2000" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 p-3 text-sm"></textarea>
                    <button class="mt-3 rounded-lg bg-slate-900 px-4 py-2 text-xs font-bold text-white">Submit report</button>
                </form>
            </details>
        </article>
    </main>
    <x-footer />
    <livewire:auth-modal />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
@endcomponent
