@component('layouts.app', ['title' => 'Black-Owned '.$category.' in '.$city.' | Noir Directory'])
    <livewire:navigation />

    <section class="border-b border-amber-900/10 bg-brand-50 px-4 py-14 sm:py-16">
        <div class="mx-auto max-w-4xl text-center">
            <nav aria-label="Breadcrumb" class="mb-4 text-xs font-semibold text-amber-700">
                <a wire:navigate href="{{ route('home') }}" class="hover:underline">Directory</a>
                <span aria-hidden="true"> / </span>
                <span>{{ $category }}</span>
            </nav>
            <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Local Black-owned businesses</p>
            <h1 class="mt-3 font-serif text-3xl font-bold text-slate-900 sm:text-5xl">
                {{ $category }} in {{ $city }}
            </h1>
            <p class="mx-auto mt-4 max-w-2xl text-sm text-slate-600 sm:text-base">
                Discover and support Black-owned {{ strtolower($category) }} businesses serving {{ $city }}.
            </p>
        </div>
    </section>

    <main class="mx-auto w-full max-w-7xl grow px-4 py-10 sm:px-6 lg:px-8">
        <livewire:business-list :category="$category" :location="$city" :landing-city="$city" />
    </main>

    <x-footer />
    <livewire:auth-modal />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
    <livewire:business-details-modal />
@endcomponent
