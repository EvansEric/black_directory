@component('layouts.app', ['title' => 'Claim '.$business->name.' | Noir Directory'])
    <livewire:navigation />
    <main class="mx-auto w-full max-w-2xl grow px-4 py-10">
        <a wire:navigate href="{{ route('businesses.show', $business) }}" class="text-sm font-semibold text-amber-700 hover:underline">&larr; Back to profile</a>
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
            <h1 class="font-serif text-3xl font-bold text-slate-900">Claim {{ $business->name }}</h1>
            <p class="mt-3 text-sm text-slate-600">Tell us how you are connected to this business. An administrator will review your request before transferring the listing.</p>
            @if (session('status'))
                <p class="mt-4 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</p>
            @endif
            @guest
                <button type="button" x-data @click="$dispatch('open-auth-modal')" class="mt-5 rounded-xl bg-amber-600 px-4 py-2 font-bold text-white">Log in or register to claim</button>
            @else
                @if (! auth()->user()->hasVerifiedEmail())
                    <a wire:navigate href="{{ route('verification.notice') }}" class="mt-5 inline-block font-semibold text-amber-700 hover:underline">Verify your email before requesting a claim</a>
                @else
                    <form method="POST" action="{{ route('businesses.claim.store', $business) }}" class="mt-5 space-y-4">
                        @csrf
                        <label for="message" class="block text-sm font-semibold text-slate-700">Your connection to this business and how we can verify it</label>
                        <textarea id="message" name="message" required minlength="20" maxlength="2000" rows="5" class="w-full rounded-xl border border-slate-300 p-3 text-sm">{{ old('message') }}</textarea>
                        @error('message') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                        <button class="rounded-xl bg-amber-600 px-4 py-2 font-bold text-white hover:bg-amber-500">Submit claim request</button>
                    </form>
                @endif
            @endguest
        </section>
    </main>
    <x-footer />
    <livewire:auth-modal />
    <livewire:add-business-modal />
    <livewire:subscription-modal />
@endcomponent
