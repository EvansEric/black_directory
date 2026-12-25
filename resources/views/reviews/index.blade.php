@component('layouts.app', ['title' => 'Customer reviews | Noir Directory'])
    <livewire:navigation />
    <main class="mx-auto w-full max-w-3xl grow px-4 py-10 sm:px-6">
        <a wire:navigate href="{{ route('home') }}" class="text-sm font-semibold text-amber-700 hover:underline">&larr; Directory</a>
        <h1 class="mt-4 font-serif text-3xl font-bold text-slate-900">Customer reviews for {{ $business->name }}</h1>
        <p class="mt-2 text-sm text-slate-600">Ratings include receipt-checked reviews. Scanning receipt text does not establish that a purchase was genuine.</p>
        <a wire:navigate href="{{ route('businesses.show', $business) }}" class="mt-3 inline-block text-sm font-semibold text-amber-700 hover:underline">View business profile</a>
        <x-review-action :business="$business" />
        <div class="mt-6 space-y-4">
            @forelse ($reviews as $review)
                <article class="rounded-2xl border border-slate-200 bg-white p-6">
                    <p class="font-bold text-slate-900">{{ $review->user->name }}</p>
                    <div class="mt-2 flex items-center gap-2">
                        <x-review-stars :rating="$review->rating" :count="1" size="text-xs" />
                        <span class="text-xs font-bold text-slate-700">{{ $review->rating }}/5</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">{{ $review->created_at->format('M j, Y') }} &middot; {{ $review->verification->verification_method === 'receipt_scan' ? 'Receipt-checked' : 'Admin-verified' }}</p>
                    @if ($review->comment)
                        <p class="mt-3 whitespace-pre-line text-sm text-slate-600">{{ $review->comment }}</p>
                    @endif
                </article>
            @empty
                <p class="text-sm text-slate-600">No reviews yet.</p>
            @endforelse
        </div>
        <div class="mt-6">{{ $reviews->links() }}</div>
    </main>
    <x-footer />
    <livewire:auth-modal />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
@endcomponent
