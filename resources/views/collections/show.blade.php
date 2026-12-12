@component('layouts.app', ['title' => $collection['title'].' | Noir Directory'])
    <livewire:navigation />
    <section class="border-b border-amber-900/10 bg-brand-50 px-4 py-16">
        <div class="mx-auto max-w-4xl text-center">
            <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Noir Directory Collections</p>
            <h1 class="mt-3 font-serif text-3xl font-bold text-slate-900 sm:text-5xl">{{ $collection['title'] }}</h1>
            <p class="mx-auto mt-4 max-w-2xl text-sm text-slate-600 sm:text-base">{{ $collection['intro'] }}</p>
        </div>
    </section>
    <main class="mx-auto w-full max-w-7xl grow px-4 py-10 sm:px-6 lg:px-8">
        <livewire:business-list :collection-slug="$slug" />
    </main>
    <x-footer />
    <livewire:auth-modal />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
    <livewire:business-details-modal />
@endcomponent
