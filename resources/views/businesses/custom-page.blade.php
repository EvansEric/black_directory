@component('layouts.app', ['title' => $page['hero_title'].' | '.$business->name])
    <main class="min-h-screen" style="background-color: {{ $page['background_color'] }}; color: {{ $page['text_color'] }};" data-custom-business-page data-custom-page-slug="{{ $business->custom_slug }}">
        @foreach ($page['sections'] as $section)
            @continue(! ($page['enabled'][$section] ?? true))

            @switch($section)
                @case('hero')
                    <section class="relative isolate flex min-h-[70vh] items-center overflow-hidden px-5 py-20 text-center text-white">
                        <div class="absolute inset-0 -z-20 bg-slate-950"></div>
                        @if ($page['hero_image'])
                            <img src="{{ asset('storage/'.$page['hero_image']) }}" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover opacity-45">
                        @elseif ($business->canAccessLogo() && $business->image)
                            <img src="{{ asset('storage/'.$business->image) }}" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover opacity-45">
                        @endif
                        <div class="absolute inset-0 -z-10" style="background: linear-gradient(135deg, {{ $page['primary_color'] }}e6, rgba(15,23,42,.9))"></div>
                        <div class="mx-auto max-w-4xl">
                            <p class="text-sm font-bold uppercase tracking-[.3em] text-white/75">{{ $business->category }}</p>
                            <h1 class="mt-5 font-serif text-5xl font-bold sm:text-7xl">{{ $page['hero_title'] }}</h1>
                            <p class="mx-auto mt-6 max-w-2xl text-xl leading-8 text-white/85">{{ $page['hero_subtitle'] }}</p>
                            <div class="mt-9 flex flex-wrap justify-center gap-3">
                                @if ($business->website && $page['hero_button'])
                                    <a href="{{ $business->website }}" target="_blank" rel="noopener noreferrer" class="rounded-xl bg-white px-6 py-3 font-bold text-slate-900 shadow-xl">{{ $page['hero_button'] }}</a>
                                @endif
                                @if ($business->phone)
                                    <a href="tel:{{ $business->phone }}" class="rounded-xl border border-white/50 px-6 py-3 font-bold text-white">Call us</a>
                                @endif
                            </div>
                        </div>
                    </section>
                    @break

                @case('about')
                    <?php if (blank($page['about'])) {
                        continue 2;
                    } ?>
                    <section class="mx-auto max-w-5xl px-6 py-20 text-center">
                        <p class="text-xs font-bold uppercase tracking-[.25em]" style="color: {{ $page['primary_color'] }}">About</p>
                        <h2 class="mt-3 font-serif text-4xl font-bold">Meet {{ $business->name }}</h2>
                        <p class="mx-auto mt-6 max-w-3xl whitespace-pre-line text-lg leading-8 opacity-75">{{ $page['about'] }}</p>
                    </section>
                    @break

                @case('gallery')
                    <?php if (! $page['gallery']) {
                        continue 2;
                    } ?>
                    <section class="bg-white px-6 py-20">
                        <div class="mx-auto max-w-7xl">
                            <h2 class="text-center font-serif text-4xl font-bold text-slate-900">Gallery</h2>
                            <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($page['gallery'] as $index => $photo)
                                    <img src="{{ asset('storage/'.$photo) }}" alt="{{ $business->name }} gallery photo {{ $index + 1 }}" class="aspect-square h-full w-full rounded-2xl object-cover shadow-sm" loading="lazy">
                                @endforeach
                            </div>
                        </div>
                    </section>
                    @break

                @case('contact')
                    <section class="mx-auto max-w-5xl px-6 py-20">
                        <div class="rounded-3xl p-8 text-white shadow-xl sm:p-12" style="background-color: {{ $page['primary_color'] }}">
                            <h2 class="font-serif text-4xl font-bold">Contact us</h2>
                            <div class="mt-8 grid gap-6 sm:grid-cols-2">
                                @if ($business->phone)<a href="tel:{{ $business->phone }}"><i class="fa-solid fa-phone mr-2"></i>{{ $business->phone }}</a>@endif
                                @if ($business->website)<a href="{{ $business->website }}" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-globe mr-2"></i>Visit our website</a>@endif
                                <a class="sm:col-span-2" href="https://www.google.com/maps/search/?api=1&query={{ rawurlencode(collect([$business->streetAddress(), $business->location, $business->zip])->filter()->implode(', ')) }}" target="_blank" rel="noopener noreferrer">
                                    <i class="fa-solid fa-location-dot mr-2"></i>{{ collect([$business->streetAddress(), $business->location, $business->zip])->filter()->implode(', ') }}
                                </a>
                            </div>
                        </div>
                    </section>
                    @break

                @case('menus')
                    <?php if (! $page['menus']) {
                        continue 2;
                    } ?>
                    <section class="mx-auto max-w-5xl px-6 py-20">
                        <h2 class="text-center font-serif text-4xl font-bold">Menus</h2>
                        <div class="mt-10 grid gap-6 md:grid-cols-3">
                            @foreach ($page['menus'] as $index => $menu)
                                <?php $menuExtension = strtolower(pathinfo($menu['path'], PATHINFO_EXTENSION)); ?>
                                <article class="overflow-hidden rounded-2xl bg-white shadow-sm">
                                    @if ($menuExtension === 'pdf')
                                        <div class="flex min-h-56 flex-col items-center justify-center p-8 text-center text-slate-900">
                                            <i class="fa-regular fa-file-pdf text-6xl text-red-600"></i>
                                        </div>
                                    @else
                                        <a href="{{ asset('storage/'.$menu['path']) }}" target="_blank" rel="noopener noreferrer">
                                            <img src="{{ asset('storage/'.$menu['path']) }}" alt="{{ $business->name }} menu {{ $index + 1 }}" class="h-full max-h-[36rem] w-full object-contain" loading="lazy">
                                        </a>
                                    @endif
                                    <h3 class="px-5 py-4 text-center text-base font-bold text-slate-900">{{ $menu['name'] }}</h3>
                                    <a href="{{ asset('storage/'.$menu['path']) }}" target="_blank" rel="noopener noreferrer" class="block border-t border-slate-100 px-5 py-4 text-center text-sm font-bold" style="color: {{ $page['primary_color'] }}">
                                        View {{ $menuExtension === 'pdf' ? 'PDF' : 'menu' }}
                                        <i class="fa-solid fa-arrow-up-right-from-square ml-1"></i>
                                    </a>
                                </article>
                            @endforeach
                        </div>
                    </section>
                    @break

                @case('hours')
                    <?php if (! collect($page['hours'])->filter()->count()) {
                        continue 2;
                    } ?>
                    <section class="mx-auto max-w-3xl px-6 py-20">
                        <h2 class="text-center font-serif text-4xl font-bold">Business hours</h2>
                        <dl class="mt-8 divide-y divide-slate-200 rounded-2xl bg-white p-6 shadow-sm">
                            @foreach ($page['hours'] as $day => $hours)
                                @if (filled($hours))
                                    <div class="flex justify-between gap-5 py-3 text-sm">
                                        <dt class="font-bold">{{ $day }}</dt>
                                        <dd class="opacity-70">{{ $hours }}</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    </section>
                    @break

                @case('social')
                    <section class="bg-white px-6 py-16 text-center">
                        <h2 class="font-serif text-3xl font-bold text-slate-900">Follow {{ $business->name }}</h2>
                        <div class="mt-6 flex flex-wrap justify-center gap-3">
                            @forelse ($business->availableSocialLinks() as $label => $link)
                                <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer" class="flex h-12 w-12 items-center justify-center rounded-full bg-slate-100" style="color: {{ $page['primary_color'] }}" aria-label="{{ $label }}">
                                    <i class="{{ $link['icon'] }} text-xl"></i>
                                </a>
                            @empty
                                <p class="w-full text-sm text-slate-500">Social links coming soon.</p>
                            @endforelse
                        </div>
                    </section>
                    @break

                @case('reviews')
                    <section class="mx-auto max-w-4xl px-6 py-20 text-center">
                        <i class="fa-solid fa-star text-3xl text-amber-500"></i>
                        @if ($business->reviews_count > 0)
                            <p class="mt-3 text-2xl font-bold">{{ number_format($business->reviews_avg_rating, 1) }} out of 5</p>
                            <p class="mt-1 opacity-60">{{ $business->reviews_count }} verified reviews</p>
                            <a href="{{ route('reviews.index', $business) }}" class="mt-5 inline-block font-bold underline" style="color: {{ $page['primary_color'] }}">Read customer reviews</a>
                        @else
                            <p class="mt-3 text-2xl font-bold">Reviews coming soon</p>
                            <p class="mt-1 opacity-60">Be the first to share your experience.</p>
                            <a href="{{ route('reviews.index', $business) }}" class="mt-5 inline-block font-bold underline" style="color: {{ $page['primary_color'] }}">View reviews</a>
                        @endif
                    </section>
                    @break

                @case('html')
                    <?php if (blank($page['custom_html'])) {
                        continue 2;
                    } ?>
                    <section class="prose mx-auto max-w-4xl px-6 py-20">{!! $page['custom_html'] !!}</section>
                    @break
            @endswitch
        @endforeach

        <footer class="bg-slate-950 px-6 py-6 text-center text-xs text-slate-400">
            Powered by <a href="{{ route('home') }}" class="font-bold text-white">Noir Directory</a>
        </footer>
    </main>
@endcomponent
