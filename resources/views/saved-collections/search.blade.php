@component('layouts.app', ['title' => 'Saved search | Noir Directory'])
    <livewire:navigation />
    <main class="mx-auto w-full max-w-4xl grow px-4 py-10 sm:px-6">
        <a wire:navigate href="{{ route('saved-collections.index') }}" class="text-sm font-semibold text-amber-700 hover:underline">Back to saved searches</a>
        <h1 class="mt-4 font-serif text-3xl font-bold text-slate-900">{{ $search->name }}</h1>
        <p class="mt-2 text-sm text-slate-600">{{ collect([$search->search, $search->location, $search->category])->filter()->implode(' · ') ?: 'All listings' }}</p>
        <div class="mt-6 space-y-3">
            @forelse ($businesses as $business)
                <article class="rounded-xl border border-slate-200 bg-white p-4">
                    <a wire:navigate href="{{ route('businesses.show', $business) }}" class="font-bold text-amber-700 hover:underline">{{ $business->name }}</a>
                    <p class="mt-1 text-sm text-slate-600">{{ $business->category }} &middot; {{ $business->location }}</p>
                </article>
            @empty
                <p class="text-sm text-slate-600">No matching businesses yet.</p>
            @endforelse
        </div>
        <div class="mt-6">{{ $businesses->links() }}</div>
    </main>
    <x-footer />
    <livewire:auth-modal />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
@endcomponent
