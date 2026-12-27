@component('layouts.app', ['title' => $page['hero_title'].' | '.$business->name, 'business' => $business, 'isDraftPreview' => $isDraftPreview ?? false])
    @php($customPageAssets = app(\App\Services\CustomPageAssets::class))
    <main class="min-h-screen" style="background-color: {{ $page['background_color'] }}; color: {{ $page['text_color'] }};" data-custom-business-page data-custom-page-slug="{{ $business->custom_slug }}"
        @unless ($isDraftPreview ?? false)
        data-business-analytics="{{ route('businesses.engagement', $business) }}"
        data-business-website="{{ $business->website }}"
        @endunless
    >
        <?php $pageData = $page; ?>
        @foreach ($pageData['sections'] as $sectionId)
            @continue(! ($pageData['enabled'][$sectionId] ?? true))
            <?php
                $section = $pageData['section_types'][$sectionId] ?? $sectionId;
                $page = array_replace($pageData, $pageData['section_content'][$sectionId] ?? []);
                if ($section === 'html') {
                    $page['custom_html'] = app(\App\Services\CustomPageSanitizer::class)->sanitize((string) $page['custom_html']);
                }
            ?>

            @switch($section)
                @case('hero')
                    <section class="relative isolate flex min-h-[70vh] items-center overflow-hidden px-5 py-20 text-center text-white">
                        <div class="absolute inset-0 -z-20 bg-slate-950"></div>
                        @if ($page['hero_image'])
                            <img src="{{ $customPageAssets->url($business, $page['hero_image']) }}" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover opacity-45">
                        @elseif ($business->canAccessLogo() && $business->image)
                            <img src="{{ $business->imageUrl() }}" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover opacity-45">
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
                    <section
                        class="bg-white px-6 py-20"
                        @if ($page['gallery_lightbox'])
                            x-data="{ lightboxOpen: false, currentPhoto: 0, activeSlide: 0, photos: @js(array_map(fn ($photo) => $customPageAssets->url($business, $photo), $page['gallery'])) }"
                            @keydown.escape.window="lightboxOpen = false"
                            @keydown.left.window="if (lightboxOpen) currentPhoto = (currentPhoto - 1 + photos.length) % photos.length"
                            @keydown.right.window="if (lightboxOpen) currentPhoto = (currentPhoto + 1) % photos.length"
                            data-custom-gallery-lightbox
                        @endif
                    >
                        <div class="mx-auto max-w-7xl">
                            <h2 class="text-center font-serif text-4xl font-bold text-slate-900">Gallery</h2>
                            @if ($page['gallery_lightbox'])
                                <div class="mx-auto mt-10 max-w-3xl" data-custom-gallery-carousel>
                                    <div class="relative mx-auto aspect-[4/3] max-h-[28rem] max-w-2xl overflow-hidden rounded-2xl bg-slate-100 shadow-sm">
                                        @foreach ($page['gallery'] as $index => $photo)
                                            <button
                                                type="button"
                                                x-show="activeSlide === {{ $index }}"
                                                x-transition.opacity
                                                @click="lightboxOpen = true; currentPhoto = {{ $index }}"
                                                class="absolute inset-0 h-full w-full"
                                                aria-label="Open {{ $business->name }} gallery photo {{ $index + 1 }}"
                                                data-custom-gallery-trigger
                                            >
                                                <img src="{{ $customPageAssets->url($business, $photo) }}" alt="{{ $business->name }} gallery photo {{ $index + 1 }}" class="h-full w-full object-contain" loading="lazy">
                                            </button>
                                        @endforeach
                                        <button type="button" @click="activeSlide = (activeSlide - 1 + photos.length) % photos.length" class="absolute left-3 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-slate-950/70 text-white shadow transition hover:bg-slate-950" aria-label="Previous gallery photo">
                                            <i class="fa-solid fa-chevron-left"></i>
                                        </button>
                                        <button type="button" @click="activeSlide = (activeSlide + 1) % photos.length" class="absolute right-3 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-slate-950/70 text-white shadow transition hover:bg-slate-950" aria-label="Next gallery photo">
                                            <i class="fa-solid fa-chevron-right"></i>
                                        </button>
                                        <span class="absolute bottom-3 left-1/2 -translate-x-1/2 rounded-full bg-slate-950/70 px-3 py-1 text-xs font-bold text-white" x-text="`${activeSlide + 1} / ${photos.length}`"></span>
                                    </div>
                                </div>
                            @else
                                <div class="mx-auto mt-10 grid max-w-5xl gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    @foreach ($page['gallery'] as $index => $photo)
                                        <img src="{{ $customPageAssets->url($business, $photo) }}" alt="{{ $business->name }} gallery photo {{ $index + 1 }}" class="aspect-[4/3] h-full max-h-64 w-full rounded-xl object-cover shadow-sm" loading="lazy">
                                    @endforeach
                                </div>
                            @endif
                        </div>
                        @if ($page['gallery_lightbox'])
                            <div
                                x-cloak
                                x-show="lightboxOpen"
                                x-transition.opacity
                                @click.self="lightboxOpen = false"
                                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/95 p-4 sm:p-10"
                                role="dialog"
                                aria-modal="true"
                                aria-label="{{ $business->name }} photo gallery"
                                data-custom-gallery-overlay
                            >
                                <button type="button" @click="lightboxOpen = false" class="absolute right-4 top-4 flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-2xl text-white transition hover:bg-white/20" aria-label="Close photo gallery">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                                <button type="button" @click.stop="currentPhoto = (currentPhoto - 1 + photos.length) % photos.length" class="absolute left-3 top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/20 sm:left-6" aria-label="Previous photo">
                                    <i class="fa-solid fa-chevron-left"></i>
                                </button>
                                <img :src="photos[currentPhoto]" :alt="`{{ $business->name }} gallery photo ${currentPhoto + 1}`" class="max-h-[70vh] max-w-[min(75vw,70rem)] rounded-xl object-contain shadow-2xl">
                                <button type="button" @click.stop="currentPhoto = (currentPhoto + 1) % photos.length" class="absolute right-3 top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/20 sm:right-6" aria-label="Next photo">
                                    <i class="fa-solid fa-chevron-right"></i>
                                </button>
                                <p class="absolute bottom-5 text-sm font-bold text-white/80" x-text="`${currentPhoto + 1} / ${photos.length}`"></p>
                            </div>
                        @endif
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

                @case('videos')
                    <?php $videoUrls = app(\App\Services\YouTubeVideo::class)->embedUrls($business->youtube_videos); ?>
                    <?php if (! $videoUrls) {
                        continue 2;
                    } ?>
                    <section class="bg-slate-50 px-6 py-20" data-custom-page-videos>
                        <div class="mx-auto max-w-5xl">
                            <h2 class="text-center font-serif text-4xl font-bold">Videos</h2>
                            <div class="mt-10 grid gap-5 {{ count($videoUrls) > 1 ? 'sm:grid-cols-2' : 'mx-auto max-w-3xl' }}">
                                @foreach ($videoUrls as $index => $videoUrl)
                                    <div class="{{ count($videoUrls) === 3 && $index === 2 ? 'sm:col-span-2 sm:mx-auto sm:w-full sm:max-w-2xl' : '' }}">
                                        <template x-if="$store.cookieConsent.media">
                                            <iframe
                                                src="{{ $videoUrl }}"
                                                title="{{ $business->name }} video {{ $index + 1 }}"
                                                class="aspect-video w-full rounded-xl border border-slate-200 bg-slate-950 shadow-sm"
                                                loading="lazy"
                                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                                referrerpolicy="strict-origin-when-cross-origin"
                                                allowfullscreen
                                            ></iframe>
                                        </template>
                                        <x-external-media-consent />
                                    </div>
                                @endforeach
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
                                        <a href="{{ $customPageAssets->url($business, $menu['path']) }}" target="_blank" rel="noopener noreferrer">
                                            <img src="{{ $customPageAssets->url($business, $menu['path']) }}" alt="{{ $business->name }} menu {{ $index + 1 }}" class="h-full max-h-[36rem] w-full object-contain" loading="lazy">
                                        </a>
                                    @endif
                                    <h3 class="px-5 py-4 text-center text-base font-bold text-slate-900">{{ $menu['name'] }}</h3>
                                    <a href="{{ $customPageAssets->url($business, $menu['path']) }}" target="_blank" rel="noopener noreferrer" class="block border-t border-slate-100 px-5 py-4 text-center text-sm font-bold" style="color: {{ $page['primary_color'] }}">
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
                        @if ($business->reviews_count > 0)
                            <div class="mt-3 flex justify-center">
                                <x-review-stars :rating="$business->reviews_avg_rating" :count="$business->reviews_count" size="text-base" />
                            </div>
                            <p class="mt-2 text-2xl font-bold">{{ number_format($business->reviews_avg_rating, 1) }} out of 5</p>
                            <p class="mt-1 opacity-60">{{ $business->reviews_count }} reviews &middot; may include receipt-checked reviews</p>
                            <a wire:navigate href="{{ route('reviews.index', $business) }}" class="mt-5 inline-block font-bold underline" style="color: {{ $page['primary_color'] }}">Read customer reviews</a>
                        @else
                            <div class="flex justify-center">
                                <x-review-stars :rating="null" :count="0" size="text-base" />
                            </div>
                            <p class="mt-3 text-2xl font-bold">Reviews coming soon</p>
                            <p class="mt-1 opacity-60">Be the first to share your experience.</p>
                            <a wire:navigate href="{{ route('reviews.index', $business) }}" class="mt-5 inline-block font-bold underline" style="color: {{ $page['primary_color'] }}">View reviews</a>
                        @endif
                    </section>
                    @break

                @case('divider')
                    <div class="mx-auto max-w-5xl px-6 py-6" data-custom-page-divider>
                        <hr aria-hidden="true" class="border-t-2" style="border-color: {{ $page['primary_color'] }}">
                    </div>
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
            Powered by <a wire:navigate href="{{ route('home') }}" class="font-bold text-white">Noir Directory</a>
        </footer>
    </main>
@endcomponent
