@component('layouts.app', ['title' => 'Customer reviews | Noir Directory'])
    <livewire:navigation />
    <main class="mx-auto w-full max-w-3xl grow px-4 py-10 sm:px-6">
        <a wire:navigate href="{{ route('home') }}" class="text-sm font-semibold text-amber-700 hover:underline">&larr; Directory</a>
        <h1 class="mt-4 font-serif text-3xl font-bold text-slate-900">Customer reviews for {{ $business->name }}</h1>
        <p class="mt-2 text-sm text-slate-600">Ratings include receipt-checked reviews. Scanning receipt text does not establish that a purchase was genuine.</p>
        <a wire:navigate href="{{ route('businesses.show', $business) }}" class="mt-3 inline-block text-sm font-semibold text-amber-700 hover:underline">View business profile</a>
        <x-review-action :business="$business" />
        <form method="GET" class="mt-5">
            <label for="review-sort" class="text-xs font-bold text-slate-600">Sort reviews</label>
            <select id="review-sort" name="sort" onchange="this.form.submit()" class="ml-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="newest" @selected($sort === 'newest')>Newest</option>
                <option value="highest" @selected($sort === 'highest')>Highest rated</option>
                <option value="lowest" @selected($sort === 'lowest')>Lowest rated</option>
                <option value="helpful" @selected($sort === 'helpful')>Most helpful</option>
            </select>
        </form>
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
                    @if ($review->response)
                        <aside class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4">
                            <p class="text-xs font-bold uppercase tracking-wide text-amber-800">Response from the business</p>
                            <p class="mt-2 whitespace-pre-line text-sm text-slate-700">{{ $review->response->response }}</p>
                        </aside>
                    @elseif (auth()->check() && (auth()->user()->is_admin || auth()->user()->is_super_admin || auth()->id() === $business->user_id))
                        <form method="POST" action="{{ route('reviews.respond', $review) }}" class="mt-4">
                            @csrf
                            <label for="response-{{ $review->id }}" class="text-xs font-bold text-slate-600">Public response</label>
                            <textarea id="response-{{ $review->id }}" name="response" required minlength="10" maxlength="2000" rows="3" class="mt-1 w-full rounded-xl border border-slate-300 p-3 text-sm"></textarea>
                            <button class="mt-2 rounded-lg bg-slate-900 px-4 py-2 text-xs font-bold text-white">Publish response</button>
                        </form>
                    @endif
                    @auth
                        <div class="mt-4 flex gap-2">
                            <form method="POST" action="{{ route('reviews.vote', $review) }}">
                                @csrf
                                <input type="hidden" name="helpful" value="1">
                                <button class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-emerald-50"><i class="fa-regular fa-thumbs-up mr-1"></i>Helpful</button>
                            </form>
                            <form method="POST" action="{{ route('reviews.vote', $review) }}">
                                @csrf
                                <input type="hidden" name="helpful" value="0">
                                <button class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50"><i class="fa-regular fa-thumbs-down mr-1"></i>Not helpful</button>
                            </form>
                            <span class="self-center text-xs text-slate-500">{{ $review->votes->where('helpful', true)->count() }} helpful</span>
                        </div>
                    @endauth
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
