@props(['business'])

@php
    $videoUrls = app(\App\Services\YouTubeVideo::class)->embedUrls($business->youtube_videos);
@endphp

@if ($videoUrls)
    <section class="mt-8" data-youtube-videos>
        <h3 class="text-xl font-bold text-slate-900">Videos</h3>
        <div class="mt-4 grid gap-4 {{ count($videoUrls) > 1 ? 'sm:grid-cols-2' : '' }}">
            @foreach ($videoUrls as $index => $url)
                <div class="{{ count($videoUrls) === 3 && $index === 2 ? 'sm:col-span-2 sm:mx-auto sm:w-full sm:max-w-xl' : '' }}">
                    <template x-if="$store.cookieConsent.media">
                        <iframe
                            src="{{ $url }}"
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
    </section>
@endif
