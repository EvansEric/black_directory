<?php

use App\Models\Business;
use App\Services\CustomPageContent;
use App\Services\CustomPageSanitizer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new
#[Layout('layouts.app')]
#[Title('Custom Page Builder | Noir Directory')]
class extends Component
{
    use WithFileUploads;

    public Business $business;

    public array $page = [];

    public $heroImage;

    public array $galleryUploads = [];

    public array $menuUploads = [];

    public function mount(Business $business, CustomPageContent $content): void
    {
        abort_unless(
            Auth::user()
                && ($business->user_id === Auth::id() || Auth::user()->is_admin || Auth::user()->is_super_admin)
                && $business->canAccessCustomPage(),
            403
        );

        $this->business = $business;
        $this->page = $content->forBusiness($business);
    }

    protected function rules(): array
    {
        return [
            'page.primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'page.background_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'page.text_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'page.hero_title' => ['required', 'string', 'max:120'],
            'page.hero_subtitle' => ['nullable', 'string', 'max:180'],
            'page.hero_button' => ['nullable', 'string', 'max:40'],
            'page.about' => ['nullable', 'string', 'max:5000'],
            'page.custom_html' => ['nullable', 'string', 'max:10000'],
            'page.hours.*' => ['nullable', 'string', 'max:80'],
            'page.hero_image' => ['nullable', 'string', 'max:500'],
            'page.gallery' => ['array', 'max:8'],
            'page.gallery.*' => ['required', 'string', 'max:500'],
            'page.gallery_lightbox' => ['boolean'],
            'page.menus' => ['array', 'max:3'],
            'page.menus.*.name' => ['required', 'string', 'max:255'],
            'page.menus.*.path' => ['required', 'string', 'max:500'],
            'heroImage' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'galleryUploads' => ['array', 'max:8'],
            'galleryUploads.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'menuUploads' => ['array', 'max:3'],
            'menuUploads.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
        ];
    }

    public function moveSection(string $section, int $direction): void
    {
        $this->authorizeOwner();

        $index = array_search($section, $this->page['sections'], true);
        $target = $index + $direction;

        if ($index === false || ! isset($this->page['sections'][$target])) {
            return;
        }

        [$this->page['sections'][$index], $this->page['sections'][$target]] =
            [$this->page['sections'][$target], $this->page['sections'][$index]];

        $this->persistSectionOrder();
    }

    public function moveSectionTo(string $section, int $position): void
    {
        $this->authorizeOwner();
        $section = trim(trim($section), "'\"");

        if (str_starts_with($section, 'section-')) {
            $section = substr($section, strlen('section-'));
        }

        $currentPosition = array_search($section, $this->page['sections'], true);

        if ($currentPosition === false) {
            abort(422, 'The requested page section does not exist.');
        }

        $targetPosition = max(0, min($position, count($this->page['sections']) - 1));

        if ($currentPosition === $targetPosition) {
            return;
        }

        $sections = $this->page['sections'];
        array_splice($sections, $currentPosition, 1);
        array_splice($sections, $targetPosition, 0, [$section]);
        $this->page['sections'] = array_values($sections);

        $this->persistSectionOrder();
    }

    public function updatedPage(mixed $value, ?string $key = null): void
    {
        if (! is_string($key)) {
            return;
        }

        if ($key === 'gallery_lightbox') {
            $this->authorizeOwner();

            $customPage = is_array($this->business->custom_page) ? $this->business->custom_page : [];
            $customPage['gallery_lightbox'] = (bool) $value;
            $this->business->update(['custom_page' => $customPage]);
            $this->dispatch('custom-page-sections-updated', slug: $this->business->custom_slug);

            return;
        }

        if (! str_starts_with($key, 'enabled.')) {
            return;
        }

        $section = substr($key, strlen('enabled.'));

        $this->authorizeOwner();
        abort_unless(in_array($section, $this->page['sections'], true), 422);

        $customPage = is_array($this->business->custom_page) ? $this->business->custom_page : [];
        $customPage['enabled'] = is_array($customPage['enabled'] ?? null) ? $customPage['enabled'] : [];
        $customPage['enabled'][$section] = (bool) $value;

        $this->business->update(['custom_page' => $customPage]);
        $this->dispatch('custom-page-sections-updated', slug: $this->business->custom_slug);
    }

    public function removeGalleryImage(int $index): void
    {
        $this->authorizeOwner();
        unset($this->page['gallery'][$index]);
        $this->page['gallery'] = array_values($this->page['gallery']);
    }

    public function removeMenu(int $index): void
    {
        $this->authorizeOwner();
        unset($this->page['menus'][$index]);
        $this->page['menus'] = array_values($this->page['menus']);
    }

    public function save(CustomPageSanitizer $sanitizer): void
    {
        $this->authorizeOwner();
        $this->validate();
        $this->business->refresh();
        $this->assertAttachedAssetsBelongToBusiness();

        if (count($this->page['gallery']) + count($this->galleryUploads) > 8) {
            $this->addError('galleryUploads', 'Your page can contain no more than 8 gallery images.');

            return;
        }

        if (count($this->page['menus']) + count($this->menuUploads) > 3) {
            $this->addError('menuUploads', 'Your page can contain no more than 3 menus.');

            return;
        }

        $saved = is_array($this->business->custom_page) ? $this->business->custom_page : [];
        $oldGallery = array_values(array_filter(
            is_array($saved['gallery'] ?? null) ? $saved['gallery'] : [],
            'is_string',
        ));
        $oldHero = is_string($saved['hero_image'] ?? null) ? $saved['hero_image'] : null;
        $oldMenus = collect(is_array($saved['menus'] ?? null) ? $saved['menus'] : [])
            ->filter(fn (mixed $menu): bool => is_array($menu) && is_string($menu['path'] ?? null))
            ->pluck('path')
            ->all();

        if ($this->heroImage) {
            $this->page['hero_image'] = $this->heroImage->store("businesses/custom-pages/{$this->business->id}/hero", 'public');
        }

        foreach (array_slice($this->galleryUploads, 0, 8 - count($this->page['gallery'])) as $image) {
            $this->page['gallery'][] = $image->store("businesses/custom-pages/{$this->business->id}/gallery", 'public');
        }

        foreach (array_slice($this->menuUploads, 0, 3 - count($this->page['menus'])) as $menu) {
            $this->page['menus'][] = [
                'name' => $menu->getClientOriginalName(),
                'path' => $menu->store("businesses/custom-pages/{$this->business->id}/menus", 'public'),
            ];
        }

        $this->page['custom_html'] = $sanitizer->sanitize((string) $this->page['custom_html']);
        $this->business->update(['custom_page' => $this->page]);

        $obsolete = array_values(array_diff($oldGallery, $this->page['gallery']));
        $currentMenus = collect($this->page['menus'])->pluck('path')->filter()->all();
        $obsolete = [...$obsolete, ...array_values(array_diff($oldMenus, $currentMenus))];
        if ($oldHero && $oldHero !== $this->page['hero_image']) {
            $obsolete[] = $oldHero;
        }
        Storage::disk('public')->delete(array_values(array_filter(
            $obsolete,
            fn (string $path): bool => $this->isOwnedAssetPath($path),
        )));

        $this->heroImage = null;
        $this->galleryUploads = [];
        $this->menuUploads = [];
        $this->dispatch('toastr', message: 'Your custom page has been published.');
    }

    private function authorizeOwner(): void
    {
        abort_unless(
            $this->business->canAccessCustomPage()
                && ($this->business->user_id === Auth::id() || Auth::user()?->is_admin || Auth::user()?->is_super_admin),
            403
        );
    }

    private function assertAttachedAssetsBelongToBusiness(): void
    {
        $saved = is_array($this->business->custom_page) ? $this->business->custom_page : [];
        $savedGallery = is_array($saved['gallery'] ?? null)
            ? $saved['gallery']
            : $this->business->availableFoodPhotos();
        $savedGallery = array_values(array_filter($savedGallery, 'is_string'));
        $savedMenus = collect(is_array($saved['menus'] ?? null) ? $saved['menus'] : [])
            ->filter(fn (mixed $menu): bool => is_array($menu) && is_string($menu['path'] ?? null))
            ->pluck('path')
            ->all();
        $savedHero = is_string($saved['hero_image'] ?? null) ? $saved['hero_image'] : null;

        if (array_diff($this->page['gallery'], $savedGallery) !== []) {
            throw ValidationException::withMessages([
                'page.gallery' => 'Gallery images must already belong to this business.',
            ]);
        }

        $menuPaths = collect($this->page['menus'])->pluck('path')->all();
        if (array_diff($menuPaths, $savedMenus) !== []) {
            throw ValidationException::withMessages([
                'page.menus' => 'Menus must already belong to this business.',
            ]);
        }

        if ($this->page['hero_image'] !== $savedHero) {
            throw ValidationException::withMessages([
                'page.hero_image' => 'The hero image must already belong to this business.',
            ]);
        }
    }

    private function isOwnedAssetPath(string $path): bool
    {
        return preg_match(
            '#^businesses/custom-pages/'.preg_quote((string) $this->business->id, '#').'/(?:hero|gallery|menus)/[A-Za-z0-9._-]+$#',
            $path,
        ) === 1;
    }

    private function persistSectionOrder(): void
    {
        $customPage = is_array($this->business->custom_page) ? $this->business->custom_page : [];
        $customPage['sections'] = $this->page['sections'];
        $this->business->update(['custom_page' => $customPage]);
        $this->dispatch('custom-page-sections-updated', slug: $this->business->custom_slug);
    }
}; ?>

<div x-data x-on:toastr="window.toastr.show($event.detail.message)" class="min-h-screen bg-slate-100">
    <livewire:navigation />
    <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-amber-700">Pro page builder</p>
                <h1 class="mt-2 font-serif text-3xl font-bold text-slate-900">Build {{ $business->name }}'s page</h1>
                <p class="mt-1 text-sm text-slate-500">Changes publish to your custom link immediately.</p>
            </div>
            @if ($business->custom_slug)
                <a href="{{ route('business.link', $business->custom_slug) }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-700">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i> View live page
                </a>
            @endif
        </div>

        @if (! $business->custom_slug)
            <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                Set a custom link while editing your business before sharing this page.
            </div>
        @endif

        <form wire:submit="save" class="grid gap-6 lg:grid-cols-[1fr_340px]">
            <div class="flex flex-col gap-5">
                <section class="rounded-2xl bg-white p-6 shadow-sm">
                    <h2 class="font-bold text-slate-900">Page theme</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-3">
                        @foreach (['primary_color' => 'Primary', 'background_color' => 'Background', 'text_color' => 'Text'] as $key => $label)
                            <label class="text-xs font-semibold text-slate-600">
                                {{ $label }}
                                <div class="mt-1 flex items-center gap-2 rounded-xl border border-slate-200 p-2">
                                    <input type="color" wire:model="page.{{ $key }}" class="h-9 w-12 rounded border-0 bg-transparent">
                                    <span class="text-xs text-slate-500" x-text="$wire.page.{{ $key }}"></span>
                                </div>
                                @error('page.'.$key) <span class="mt-1 block text-red-500">{{ $message }}</span> @enderror
                            </label>
                        @endforeach
                    </div>
                </section>

                @if ($page['enabled']['hero'] ?? true)
                <section class="rounded-2xl bg-white p-6 shadow-sm" style="order: {{ array_search('hero', $page['sections'], true) }}">
                    <h2 class="font-bold text-slate-900">Hero</h2>
                    <div class="mt-4 space-y-4">
                        <input wire:model="page.hero_title" maxlength="120" class="w-full rounded-xl border border-slate-200 px-4 py-3" placeholder="Page title">
                        @error('page.hero_title') <p class="text-xs text-red-500">{{ $message }}</p> @enderror
                        <input wire:model="page.hero_subtitle" maxlength="180" class="w-full rounded-xl border border-slate-200 px-4 py-3" placeholder="Subtitle">
                        <input wire:model="page.hero_button" maxlength="40" class="w-full rounded-xl border border-slate-200 px-4 py-3" placeholder="Website button label">
                        <label class="block text-xs font-semibold text-slate-600">
                            Hero image
                            <input type="file" wire:model="heroImage" accept="image/jpeg,image/png,image/webp" class="mt-1 w-full rounded-xl border border-slate-200 p-2 text-sm">
                        </label>
                        @if ($page['hero_image'])
                            <img src="{{ asset('storage/'.$page['hero_image']) }}" alt="" class="h-40 w-full rounded-xl object-cover">
                        @endif
                    </div>
                </section>
                @endif

                @if ($page['enabled']['about'] ?? true)
                <section class="rounded-2xl bg-white p-6 shadow-sm" style="order: {{ array_search('about', $page['sections'], true) }}">
                    <h2 class="font-bold text-slate-900">About</h2>
                    <label class="mt-4 block text-xs font-semibold text-slate-600">
                        About content
                        <textarea wire:model="page.about" rows="6" maxlength="5000" class="mt-1 w-full rounded-xl border border-slate-200 p-4"></textarea>
                    </label>
                </section>
                @endif

                @if ($page['enabled']['html'] ?? false)
                <section class="rounded-2xl bg-white p-6 shadow-sm" style="order: {{ array_search('html', $page['sections'], true) }}">
                    <h2 class="font-bold text-slate-900">Custom HTML</h2>
                    <label class="mt-5 block text-xs font-semibold text-slate-600">
                        HTML content
                        <textarea wire:model="page.custom_html" rows="7" maxlength="10000" class="mt-1 w-full rounded-xl border border-slate-200 p-4 font-mono text-sm" placeholder="<h2>Our story</h2><p>...</p>"></textarea>
                        <span class="mt-1 block text-xs font-normal text-slate-500">Scripts, forms, styles, and event handlers are removed. Links are allowed.</span>
                    </label>
                </section>
                @endif

                @if ($page['enabled']['hours'] ?? true)
                <section class="rounded-2xl bg-white p-6 shadow-sm" style="order: {{ array_search('hours', $page['sections'], true) }}">
                    <h2 class="font-bold text-slate-900">Business hours</h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ($page['hours'] as $day => $hours)
                            <label class="text-xs font-semibold text-slate-600">
                                {{ $day }}
                                <input wire:model="page.hours.{{ $day }}" maxlength="80" placeholder="9:00 AM - 5:00 PM or Closed" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2.5">
                            </label>
                        @endforeach
                    </div>
                </section>
                @endif

                @if ($page['enabled']['videos'] ?? true)
                <section class="rounded-2xl bg-white p-6 shadow-sm" data-builder-section="videos" style="order: {{ array_search('videos', $page['sections'], true) }}">
                    <h2 class="font-bold text-slate-900">Videos</h2>
                    <p class="mt-1 text-xs text-slate-500">Displays up to 3 YouTube videos saved in the business listing editor.</p>
                    @php
                        $videoUrls = app(\App\Services\YouTubeVideo::class)->embedUrls($business->youtube_videos);
                    @endphp
                    @if ($videoUrls)
                        <div class="mt-4 grid gap-3 sm:grid-cols-3">
                            @foreach ($videoUrls as $index => $videoUrl)
                                <div class="overflow-hidden rounded-xl bg-slate-100" wire:key="custom-page-video-{{ $index }}">
                                    <iframe
                                        src="{{ $videoUrl }}"
                                        title="{{ $business->name }} video {{ $index + 1 }}"
                                        class="aspect-video w-full border-0"
                                        loading="lazy"
                                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                        referrerpolicy="strict-origin-when-cross-origin"
                                        allowfullscreen
                                    ></iframe>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">No YouTube videos are added to this listing yet. The section will be hidden on the live page until videos are saved.</p>
                    @endif
                </section>
                @endif

                @if ($page['enabled']['menus'] ?? true)
                <section class="rounded-2xl bg-white p-6 shadow-sm" style="order: {{ array_search('menus', $page['sections'], true) }}">
                    <h2 class="font-bold text-slate-900">Menus</h2>
                    <p class="mt-1 text-xs text-slate-500">Upload up to 3 menus to display as images or PDF links.</p>
                    <div class="mt-4 space-y-3">
                        @foreach ($page['menus'] as $index => $menu)
                            <div class="flex items-center gap-3 rounded-xl border border-slate-200 p-3" wire:key="page-menu-{{ $index }}">
                                <i class="fa-{{ strtolower(pathinfo($menu['path'], PATHINFO_EXTENSION)) === 'pdf' ? 'regular' : 'solid' }} fa-file{{ strtolower(pathinfo($menu['path'], PATHINFO_EXTENSION)) === 'pdf' ? '-pdf text-red-600' : '-image text-amber-600' }}"></i>
                                <span class="min-w-0 flex-1 truncate text-sm font-semibold text-slate-700">{{ $menu['name'] }}</span>
                                <a href="{{ asset('storage/'.$menu['path']) }}" target="_blank" rel="noopener noreferrer" class="text-xs font-bold text-amber-700">View</a>
                                <button type="button" wire:click="removeMenu({{ $index }})" class="text-red-600" aria-label="Remove {{ $menu['name'] }}">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </div>
                        @endforeach
                    </div>
                    <input type="file" wire:model="menuUploads" multiple accept="image/jpeg,image/png,image/webp,application/pdf" class="mt-4 w-full rounded-xl border border-slate-200 p-2 text-sm">
                    <p class="mt-1 text-xs text-slate-500">Up to 3 total menus. JPG, PNG, WebP or PDF, 8 MB each.</p>
                    @error('menuUploads') <p class="text-xs text-red-500">{{ $message }}</p> @enderror
                    @error('menuUploads.*') <p class="text-xs text-red-500">{{ $message }}</p> @enderror
                </section>
                @endif

                @if ($page['enabled']['gallery'] ?? true)
                <section class="rounded-2xl bg-white p-6 shadow-sm" style="order: {{ array_search('gallery', $page['sections'], true) }}">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="font-bold text-slate-900">Gallery</h2>
                            <p class="mt-1 text-xs text-slate-500">Choose how visitors view your gallery photos.</p>
                        </div>
                        <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-semibold text-slate-700">
                            <input type="checkbox" wire:model.live="page.gallery_lightbox" class="h-4 w-4 rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                            Enable carousel and lightbox
                        </label>
                    </div>
                    @error('page.gallery_lightbox') <p class="mt-2 text-xs text-red-500">{{ $message }}</p> @enderror
                    <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach ($page['gallery'] as $index => $image)
                            <div class="relative aspect-square overflow-hidden rounded-xl" wire:key="page-gallery-{{ $index }}">
                                <img src="{{ asset('storage/'.$image) }}" alt="Gallery image {{ $index + 1 }}" class="h-full w-full object-cover">
                                <button type="button" wire:click="removeGalleryImage({{ $index }})" class="absolute right-2 top-2 flex h-7 w-7 items-center justify-center rounded-full bg-white text-red-600 shadow" aria-label="Remove image">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>
                        @endforeach
                    </div>
                    <input type="file" wire:model="galleryUploads" multiple accept="image/jpeg,image/png,image/webp" class="mt-4 w-full rounded-xl border border-slate-200 p-2 text-sm">
                    <p class="mt-1 text-xs text-slate-500">Up to 8 images. JPG, PNG or WebP, 4 MB each.</p>
                    @error('galleryUploads') <p class="text-xs text-red-500">{{ $message }}</p> @enderror
                </section>
                @endif

                @if ($page['enabled']['contact'] ?? true)
                    <section class="rounded-2xl bg-white p-6 shadow-sm" data-builder-section="contact" style="order: {{ array_search('contact', $page['sections'], true) }}">
                        <h2 class="font-bold text-slate-900">Contact section</h2>
                        <p class="mt-1 text-xs text-slate-500">Uses the phone, website, and address from the business profile.</p>
                        <div class="mt-4 grid gap-2 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">
                            <span>{{ $business->phone ?: 'No phone number added' }}</span>
                            <span>{{ $business->website ?: 'No website added' }}</span>
                            <span>{{ collect([$business->streetAddress(), $business->location, $business->zip])->filter()->implode(', ') }}</span>
                        </div>
                    </section>
                @endif

                @if ($page['enabled']['social'] ?? true)
                    <section class="rounded-2xl bg-white p-6 shadow-sm" data-builder-section="social" style="order: {{ array_search('social', $page['sections'], true) }}">
                        <h2 class="font-bold text-slate-900">Social section</h2>
                        <p class="mt-1 text-xs text-slate-500">Uses the social links saved in the business profile.</p>
                        <div class="mt-4 flex flex-wrap gap-2">
                            @forelse ($business->availableSocialLinks() as $label => $link)
                                <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700">{{ $label }}</span>
                            @empty
                                <p class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">No social links are added yet. The live page will show a placeholder until links are saved.</p>
                            @endforelse
                        </div>
                    </section>
                @endif

                @if ($page['enabled']['reviews'] ?? true)
                    <section class="rounded-2xl bg-white p-6 shadow-sm" data-builder-section="reviews" style="order: {{ array_search('reviews', $page['sections'], true) }}">
                        <h2 class="font-bold text-slate-900">Reviews section</h2>
                        <p class="mt-1 text-xs text-slate-500">Displays the business rating and links to customer reviews automatically.</p>
                        @if ($business->reviews_count)
                            <p class="mt-4 font-bold text-slate-800">{{ number_format($business->reviews_avg_rating, 1) }} out of 5</p>
                        @else
                            <p class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">No reviews yet. The live page will show a placeholder until a review is published.</p>
                        @endif
                    </section>
                @endif
            </div>

            <aside class="h-fit space-y-5 lg:sticky lg:top-6">
                <section class="rounded-2xl bg-white p-6 shadow-sm">
                    <h2 class="font-bold text-slate-900">Sections</h2>
                    <p class="mt-1 text-xs text-slate-500">Drag a handle to reorder sections, or use the arrow buttons.</p>
                    <div class="mt-4 space-y-2" wire:sort="moveSectionTo">
                        @foreach ($page['sections'] as $index => $section)
                            <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-3" wire:key="section-{{ $section }}" wire:sort:item="'{{ $section }}'">
                                <button type="button" wire:sort:handle class="cursor-grab touch-none text-slate-400 active:cursor-grabbing" aria-label="Drag to reorder {{ $section === 'html' ? 'Custom HTML' : $section }}">
                                    <i class="fa-solid fa-grip-vertical"></i>
                                </button>
                                <input type="checkbox" wire:model.live="page.enabled.{{ $section }}" wire:sort:ignore class="rounded border-slate-300 text-amber-600">
                                <span class="flex-1 text-sm font-semibold capitalize text-slate-700">{{ $section === 'html' ? 'Custom HTML' : $section }}</span>
                                <button type="button" wire:click="moveSection('{{ $section }}', -1)" wire:sort:ignore @disabled($index === 0) class="text-slate-400 hover:text-slate-800 disabled:opacity-20" aria-label="Move {{ $section }} up">
                                    <i class="fa-solid fa-chevron-up"></i>
                                </button>
                                <button type="button" wire:click="moveSection('{{ $section }}', 1)" wire:sort:ignore @disabled($index === count($page['sections']) - 1) class="text-slate-400 hover:text-slate-800 disabled:opacity-20" aria-label="Move {{ $section }} down">
                                    <i class="fa-solid fa-chevron-down"></i>
                                </button>
                            </div>
                        @endforeach
                    </div>
                </section>

                <button type="submit" wire:loading.attr="disabled" class="w-full rounded-xl bg-amber-600 px-5 py-3 font-bold text-white shadow-lg shadow-amber-900/20 transition hover:bg-amber-500">
                    <span wire:loading.remove wire:target="save">Publish changes</span>
                    <span wire:loading wire:target="save">Publishing...</span>
                </button>
            </aside>
        </form>
    </main>
</div>
