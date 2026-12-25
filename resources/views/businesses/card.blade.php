@component('layouts.app', ['title' => $business->name.' - Virtual Business Card'])
    @php
        $address = collect([$business->streetAddress(), $business->location, $business->zip])->filter()->implode(', ');
        $description = \Illuminate\Support\Str::limit(app(\App\Services\BusinessDescription::class)->plainText($business), 240);
    @endphp
    <main class="flex min-h-screen w-full items-center justify-center bg-slate-950/95 sm:px-4 sm:py-8">
        <article class="min-h-screen w-full max-w-lg overflow-hidden bg-white shadow-2xl sm:min-h-0 sm:rounded-[2.5rem]" data-virtual-business-card
            data-business-analytics="{{ route('businesses.engagement', $business) }}"
            data-business-website="{{ $business->websiteLink() === $business->website ? $business->website : '' }}">
            <section class="relative overflow-hidden bg-[#17614d] px-6 pb-24 pt-12 text-center text-white sm:pt-14">
                <div class="pointer-events-none absolute -left-20 top-24 h-52 w-52 rounded-full border-[36px] border-white/5"></div>
                <div class="pointer-events-none absolute -right-28 -top-12 h-72 w-72 rounded-full bg-white/5"></div>

                <div class="relative mx-auto flex h-40 w-40 items-center justify-center overflow-hidden rounded-full border-4 border-white/90 bg-slate-100 shadow-xl ring-8 ring-white/10">
                    @if ($business->canAccessLogo() && $business->image)
                        <img src="{{ $business->imageUrl() }}" alt="{{ $business->name }} logo" class="h-full w-full object-cover">
                    @else
                        <span class="font-serif text-6xl font-bold text-[#17614d]">{{ strtoupper(substr($business->name, 0, 1)) }}</span>
                    @endif
                </div>

                <h1 class="relative mt-9 font-serif text-4xl font-bold text-white sm:text-5xl">{{ $business->name }}</h1>
                <p class="relative mt-3 text-lg font-medium text-white/75">{{ $business->category }}</p>
                <div class="relative mt-4 flex flex-col items-center gap-2">
                    <x-review-stars :rating="$business->reviews_count > 0 ? $business->reviews_avg_rating : null" :count="$business->reviews_count" size="text-base" />
                    <p class="text-sm font-bold text-white/90">
                        @if ($business->reviews_count > 0)
                            {{ number_format($business->reviews_avg_rating, 1) }} out of 5 ({{ $business->reviews_count }} {{ $business->reviews_count === 1 ? 'review' : 'reviews' }})
                        @else
                            No reviews
                        @endif
                    </p>
                    @if ($business->reviews_count > 0)<p class="text-xs text-white/75">May include receipt-checked reviews</p>@endif
                </div>
            </section>

            <div class="relative z-10 -mt-12 flex items-start justify-center gap-7 px-6">
                @if ($business->phone)
                    <a href="tel:{{ $business->phone }}" aria-label="Call {{ $business->name }}" class="flex h-20 w-20 items-center justify-center rounded-full bg-white text-[#17614d] shadow-lg ring-1 ring-slate-100">
                        <i class="fa-solid fa-phone text-2xl"></i>
                    </a>
                @endif
                @if ($business->websiteLink())
                    <a href="{{ $business->websiteLink() }}" target="_blank" rel="noopener noreferrer" aria-label="Visit website" class="flex h-20 w-20 items-center justify-center rounded-full bg-white text-[#17614d] shadow-lg ring-1 ring-slate-100">
                        <i class="fa-solid fa-globe text-2xl"></i>
                    </a>
                @endif
                <a href="https://www.google.com/maps/search/?api=1&query={{ rawurlencode($address) }}" target="_blank" rel="noopener noreferrer" aria-label="Get directions" class="flex h-20 w-20 items-center justify-center rounded-full bg-white text-[#17614d] shadow-lg ring-1 ring-slate-100">
                    <i class="fa-solid fa-location-dot text-2xl"></i>
                </a>
            </div>

            <section class="px-7 pb-10 pt-14 sm:px-10">
                <p class="text-center text-lg leading-8 text-slate-500">{{ $description }}</p>

                <div class="mt-9 flex justify-center">
                    <div class="rounded-3xl border border-emerald-100 bg-emerald-50/60 p-4 text-center">
                        <img
                            src="data:image/svg+xml;base64,{{ base64_encode($vCardQrCode) }}"
                            alt="Scan to save {{ $business->name }} as a contact"
                            class="mx-auto h-44 w-44 rounded-2xl bg-white p-2 shadow-sm"
                            data-vcard-qr-code
                        >
                        <p class="mt-3 text-sm font-bold text-[#17614d]">Scan to save contact</p>
                    </div>
                </div>

                <div class="mt-9 space-y-6">
                    @if ($business->phone)
                        <a href="tel:{{ $business->phone }}" class="flex items-center gap-5">
                            <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-[#17614d]"><i class="fa-solid fa-phone"></i></span>
                            <span><span class="block text-xs font-bold uppercase tracking-widest text-slate-400">Phone</span><span class="mt-1 block text-lg font-semibold text-slate-800">{{ $business->phone }}</span></span>
                        </a>
                    @endif
                    @if ($business->websiteLink())
                        <a href="{{ $business->websiteLink() }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-5">
                            <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-[#17614d]"><i class="fa-solid fa-globe"></i></span>
                            <span class="min-w-0"><span class="block text-xs font-bold uppercase tracking-widest text-slate-400">Website</span><span class="mt-1 block truncate text-lg font-semibold text-slate-800">{{ $business->website }}</span></span>
                        </a>
                    @endif
                    <a href="https://www.google.com/maps/search/?api=1&query={{ rawurlencode($address) }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-5">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-[#17614d]"><i class="fa-solid fa-location-dot"></i></span>
                        <span><span class="block text-xs font-bold uppercase tracking-widest text-slate-400">Address</span><span class="mt-1 block font-semibold leading-6 text-slate-800">{{ $address }}</span></span>
                    </a>
                </div>

                <a href="{{ route('businesses.vcard', $business) }}" class="mt-8 flex w-full items-center justify-center gap-2 rounded-2xl bg-[#17614d] px-5 py-4 font-bold text-white">
                    <i class="fa-solid fa-address-card"></i>
                    Download contact
                </a>
                <a wire:navigate href="{{ route('businesses.show', $business) }}" class="mt-5 block text-center text-sm font-bold text-[#17614d]">View full directory profile</a>
            </section>
        </article>
    </main>
@endcomponent
