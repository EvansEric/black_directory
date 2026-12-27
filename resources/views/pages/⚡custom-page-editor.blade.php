<?php

use App\Models\Business;
use App\Services\CustomPageAssets;
use App\Services\CustomPageContent;
use App\Services\CustomPageSanitizer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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

    public array $sectionHeroImages = [];

    public array $sectionGalleryUploads = [];

    public array $sectionMenuUploads = [];

    public function mount(Business $business, CustomPageContent $content): void
    {
        abort_unless($business->canEditCustomPage(Auth::user()), 403);

        $this->business = $business;
        $this->page = $content->forDraft($business);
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
            'page.sections' => ['present', 'array'],
            'page.sections.*' => ['required', 'string', 'distinct', Rule::in([...CustomPageContent::SECTIONS, ...array_keys($this->page['section_types'])])],
            'page.section_types' => ['present', 'array'],
            'page.section_types.*' => ['required', Rule::in(CustomPageContent::SECTIONS)],
            'page.section_content' => ['present', 'array'],
            'page.section_content.*' => ['required', 'array:hero_image,hero_title,hero_subtitle,hero_button,about,gallery,gallery_lightbox,menus,hours,custom_html', 'required_array_keys:hero_image,hero_title,hero_subtitle,hero_button,about,gallery,gallery_lightbox,menus,hours,custom_html'],
            'page.section_content.*.hero_title' => ['required', 'string', 'max:120'],
            'page.section_content.*.hero_subtitle' => ['nullable', 'string', 'max:180'],
            'page.section_content.*.hero_button' => ['nullable', 'string', 'max:40'],
            'page.section_content.*.hero_image' => ['nullable', 'string', 'max:500'],
            'page.section_content.*.about' => ['nullable', 'string', 'max:5000'],
            'page.section_content.*.custom_html' => ['nullable', 'string', 'max:10000'],
            'page.section_content.*.hours.*' => ['nullable', 'string', 'max:80'],
            'page.section_content.*.gallery' => ['present', 'array', 'max:8'],
            'page.section_content.*.gallery.*' => ['required', 'string', 'max:500'],
            'page.section_content.*.gallery_lightbox' => ['boolean'],
            'page.section_content.*.menus' => ['present', 'array', 'max:3'],
            'page.section_content.*.menus.*.name' => ['required', 'string', 'max:255'],
            'page.section_content.*.menus.*.path' => ['required', 'string', 'max:500'],
            'page.enabled' => ['present', 'array'],
            'page.enabled.*' => ['boolean'],
            'page.menus' => ['array', 'max:3'],
            'page.menus.*.name' => ['required', 'string', 'max:255'],
            'page.menus.*.path' => ['required', 'string', 'max:500'],
            'heroImage' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'galleryUploads' => ['array', 'max:8'],
            'galleryUploads.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'menuUploads' => ['array', 'max:3'],
            'menuUploads.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
            'sectionHeroImages.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'sectionGalleryUploads.*' => ['array', 'max:8'],
            'sectionGalleryUploads.*.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'sectionMenuUploads.*' => ['array', 'max:3'],
            'sectionMenuUploads.*.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
        ];
    }

    public function addSection(string $type, CustomPageContent $content): void
    {
        $this->authorizeOwner();
        abort_unless(in_array($type, CustomPageContent::SECTIONS, true), 422);

        $id = 'copy_'.Str::uuid()->toString();
        $this->page['sections'][] = $id;
        $this->page['section_types'][$id] = $type;
        $this->page['section_content'][$id] = $content->sectionDefaults($this->business);
        $this->page['enabled'][$id] = true;
    }

    public function removeSection(string $id): void
    {
        $this->authorizeOwner();
        $index = array_search($id, $this->page['sections'], true);
        abort_if($index === false, 422);

        array_splice($this->page['sections'], $index, 1);
        unset($this->page['enabled'][$id], $this->page['section_types'][$id], $this->page['section_content'][$id]);
        unset($this->sectionHeroImages[$id], $this->sectionGalleryUploads[$id], $this->sectionMenuUploads[$id]);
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
    }

    public function updatedPage(mixed $value, ?string $key = null): void
    {
        if (! is_string($key)) {
            return;
        }

        if (! str_starts_with($key, 'enabled.')) {
            return;
        }

        $section = substr($key, strlen('enabled.'));

        $this->authorizeOwner();
        abort_unless(in_array($section, $this->page['sections'], true), 422);
    }

    public function removeGalleryImage(int $index, ?string $section = null): void
    {
        $this->authorizeOwner();
        if ($section !== null) {
            abort_unless(isset($this->page['section_content'][$section]), 422);
            unset($this->page['section_content'][$section]['gallery'][$index]);
            $this->page['section_content'][$section]['gallery'] = array_values($this->page['section_content'][$section]['gallery']);
        } else {
            unset($this->page['gallery'][$index]);
            $this->page['gallery'] = array_values($this->page['gallery']);
        }
    }

    public function removeMenu(int $index, ?string $section = null): void
    {
        $this->authorizeOwner();
        if ($section !== null) {
            abort_unless(isset($this->page['section_content'][$section]), 422);
            unset($this->page['section_content'][$section]['menus'][$index]);
            $this->page['section_content'][$section]['menus'] = array_values($this->page['section_content'][$section]['menus']);
        } else {
            unset($this->page['menus'][$index]);
            $this->page['menus'] = array_values($this->page['menus']);
        }
    }

    public function saveDraft(CustomPageSanitizer $sanitizer, CustomPageAssets $assets): void
    {
        $this->persist($sanitizer, $assets, false);
    }

    public function save(CustomPageSanitizer $sanitizer, CustomPageAssets $assets): void
    {
        $this->persist($sanitizer, $assets, true);
    }

    private function persist(CustomPageSanitizer $sanitizer, CustomPageAssets $assets, bool $publish): void
    {
        $this->authorizeOwner();
        $this->validate();
        $ids = array_keys($this->page['section_types']);
        $contentIds = array_keys($this->page['section_content']);
        sort($ids);
        sort($contentIds);
        if ($ids !== $contentIds || array_diff($ids, $this->page['sections']) !== []
            || array_diff(array_keys($this->page['enabled']), [...CustomPageContent::SECTIONS, ...$ids]) !== []
            || array_diff(array_keys($this->sectionHeroImages), $ids) !== []
            || array_diff(array_keys($this->sectionGalleryUploads), $ids) !== []
            || array_diff(array_keys($this->sectionMenuUploads), $ids) !== []
            || collect($ids)->contains(fn ($id) => ! is_string($id) || ! preg_match('/^copy_[0-9a-f-]{36}$/', $id))) {
            throw ValidationException::withMessages(['page.sections' => 'The page sections are invalid.']);
        }
        if (count($this->page['gallery']) + count($this->galleryUploads) > 8) {
            $this->addError('galleryUploads', 'Your page can contain no more than 8 gallery images.');

            return;
        }

        if (count($this->page['menus']) + count($this->menuUploads) > 3) {
            $this->addError('menuUploads', 'Your page can contain no more than 3 menus.');

            return;
        }

        foreach ($ids as $id) {
            if (count($this->page['section_content'][$id]['gallery']) + count($this->sectionGalleryUploads[$id] ?? []) > 8) {
                $this->addError('sectionGalleryUploads.'.$id, 'A gallery can contain no more than 8 images.');

                return;
            }
            if (count($this->page['section_content'][$id]['menus']) + count($this->sectionMenuUploads[$id] ?? []) > 3) {
                $this->addError('sectionMenuUploads.'.$id, 'A section can contain no more than 3 menus.');

                return;
            }
        }

        $oldDraftPaths = [];
        $oldPublishedPaths = [];
        $newUploads = [];
        $newPublishedPaths = [];
        $page = $this->page;
        $page['sections_version'] = 1;

        DB::transaction(function () use ($sanitizer, $assets, $publish, &$page, &$oldDraftPaths, &$oldPublishedPaths, &$newUploads, &$newPublishedPaths): void {
            $this->business = Business::query()->lockForUpdate()->findOrFail($this->business->id);
            $this->authorizeOwner();
            $this->assertAttachedAssetsBelongToBusiness();
            $oldDraftPaths = $assets->paths($this->business->custom_page_draft);
            $oldPublishedPaths = $assets->paths($this->business->custom_page);

            try {
                if ($this->heroImage) {
                    $page['hero_image'] = $newUploads[] = $assets->store($this->business, $this->heroImage, 'hero');
                }

                foreach ($this->galleryUploads as $image) {
                    $page['gallery'][] = $newUploads[] = $assets->store($this->business, $image, 'gallery');
                }

                foreach ($this->menuUploads as $menu) {
                    $page['menus'][] = [
                        'name' => $menu->getClientOriginalName(),
                        'path' => $newUploads[] = $assets->store($this->business, $menu, 'menus'),
                    ];
                }

                $page['custom_html'] = $sanitizer->sanitize((string) $page['custom_html']);

                foreach ($page['section_content'] as $id => &$section) {
                    if ($this->sectionHeroImages[$id] ?? null) {
                        $section['hero_image'] = $newUploads[] = $assets->store($this->business, $this->sectionHeroImages[$id], 'hero');
                    }
                    foreach ($this->sectionGalleryUploads[$id] ?? [] as $image) {
                        $section['gallery'][] = $newUploads[] = $assets->store($this->business, $image, 'gallery');
                    }
                    foreach ($this->sectionMenuUploads[$id] ?? [] as $menu) {
                        $section['menus'][] = [
                            'name' => $menu->getClientOriginalName(),
                            'path' => $newUploads[] = $assets->store($this->business, $menu, 'menus'),
                        ];
                    }
                    $section['custom_html'] = $sanitizer->sanitize((string) $section['custom_html']);
                }
                unset($section);

                if ($publish) {
                    $published = [];
                    $publishPath = function (string $path) use ($assets, &$published, &$newPublishedPaths): string {
                        return $published[$path] ??= $assets->publish($this->business, $path, $newPublishedPaths);
                    };
                    if ($page['hero_image']) {
                        $page['hero_image'] = $publishPath($page['hero_image']);
                    }
                    $page['gallery'] = array_map($publishPath, $page['gallery']);
                    foreach ($page['menus'] as &$menu) {
                        $menu['path'] = $publishPath($menu['path']);
                    }
                    unset($menu);
                    foreach ($page['section_content'] as &$section) {
                        if ($section['hero_image']) {
                            $section['hero_image'] = $publishPath($section['hero_image']);
                        }
                        $section['gallery'] = array_map($publishPath, $section['gallery']);
                        foreach ($section['menus'] as &$menu) {
                            $menu['path'] = $publishPath($menu['path']);
                        }
                        unset($menu);
                    }
                    unset($section);
                }

                if (! $this->business->update($publish
                    ? ['custom_page' => $page, 'custom_page_draft' => null]
                    : ['custom_page_draft' => $page])) {
                    throw new \RuntimeException('The custom page could not be saved.');
                }
            } catch (\Throwable $exception) {
                $assets->deletePublishedPaths($this->business, $newPublishedPaths);
                $assets->deleteDraftPaths($this->business, $newUploads);
                throw $exception;
            }
        });

        $this->page = $page;
        $assets->deleteDraftPaths($this->business, array_values(array_diff(
            [...$oldDraftPaths, ...$newUploads],
            $publish ? [] : $assets->paths($page),
        )));

        if ($publish) {
            $assets->deletePublishedPaths($this->business, array_values(array_diff($oldPublishedPaths, $assets->paths($page))));
        }

        $this->heroImage = null;
        $this->galleryUploads = [];
        $this->menuUploads = [];
        $this->sectionHeroImages = [];
        $this->sectionGalleryUploads = [];
        $this->sectionMenuUploads = [];
        $this->dispatch('toastr', message: $publish ? 'Your custom page has been published.' : 'Your draft has been saved.');
        $this->dispatch($publish ? 'custom-page-sections-updated' : 'custom-page-draft-saved', slug: $this->business->custom_slug);
    }

    private function authorizeOwner(): void
    {
        abort_unless($this->business->canEditCustomPage(Auth::user()), 403);
    }

    private function assertAttachedAssetsBelongToBusiness(): void
    {
        $saved = is_array($this->business->custom_page) ? $this->business->custom_page : [];
        $draft = is_array($this->business->custom_page_draft) ? $this->business->custom_page_draft : [];
        $savedSections = array_filter([...array_values(is_array($saved['section_content'] ?? null) ? $saved['section_content'] : []),
            ...array_values(is_array($draft['section_content'] ?? null) ? $draft['section_content'] : [])], 'is_array');
        $savedGallery = [...(is_array($saved['gallery'] ?? null) ? $saved['gallery'] : $this->business->availableFoodPhotos()),
            ...(is_array($draft['gallery'] ?? null) ? $draft['gallery'] : [])];
        $savedGallery = array_values(array_filter($savedGallery, 'is_string'));
        $savedMenus = collect([...(is_array($saved['menus'] ?? null) ? $saved['menus'] : []), ...(is_array($draft['menus'] ?? null) ? $draft['menus'] : [])])
            ->filter(fn (mixed $menu): bool => is_array($menu) && is_string($menu['path'] ?? null))
            ->pluck('path')
            ->all();
        $savedHeroes = array_filter([$saved['hero_image'] ?? null, $draft['hero_image'] ?? null], 'is_string');

        foreach ($savedSections as $section) {
            $savedGallery = [...$savedGallery, ...(is_array($section['gallery'] ?? null) ? $section['gallery'] : [])];
            $savedMenus = [...$savedMenus, ...collect($section['menus'] ?? [])->pluck('path')->filter()->all()];
            if (is_string($section['hero_image'] ?? null)) {
                $savedHeroes[] = $section['hero_image'];
            }
        }
        $sections = [$this->page, ...array_values($this->page['section_content'])];
        foreach ($sections as $section) {
            if (array_diff($section['gallery'], $savedGallery) !== []) {
                throw ValidationException::withMessages([
                    'page.gallery' => 'Gallery images must already belong to this business.',
                ]);
            }

            $menuPaths = collect($section['menus'])->pluck('path')->all();
            if (array_diff($menuPaths, $savedMenus) !== []) {
                throw ValidationException::withMessages([
                    'page.menus' => 'Menus must already belong to this business.',
                ]);
            }

            if ($section['hero_image'] !== null && ! in_array($section['hero_image'], $savedHeroes, true)) {
                throw ValidationException::withMessages([
                    'page.hero_image' => 'The hero image must already belong to this business.',
                ]);
            }
        }
    }

}; ?>

<div
    x-data="{ previewOpen: false, previewMode: 'desktop', previewVersion: 0 }"
    x-on:toastr="window.toastr.show($event.detail.message)"
    x-on:custom-page-draft-saved="previewVersion++"
    x-on:custom-page-sections-updated="previewVersion++"
    class="min-h-screen bg-slate-100"
>
    <livewire:navigation />
    <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-amber-700">Pro page builder</p>
                <h1 class="mt-2 font-serif text-3xl font-bold text-slate-900">Build {{ $business->name }}'s page</h1>
                <p class="mt-1 text-sm text-slate-500">Save a draft to preview it. Changes go live only when published.</p>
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

        @if ($errors->any())
            <div role="alert" class="mb-6 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-800">
                <p class="font-bold">Please fix the following before saving:</p>
                <ul class="mt-2 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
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

                @foreach ($page['sections'] as $index => $sectionId)
                @php
                    $section = $page['section_types'][$sectionId] ?? $sectionId;
                    $isCopy = isset($page['section_types'][$sectionId]);
                    $sectionPage = $isCopy ? $page['section_content'][$sectionId] : $page;
                    $fieldPrefix = $isCopy ? 'page.section_content.'.$sectionId.'.' : 'page.';
                @endphp
                @continue(! ($page['enabled'][$sectionId] ?? true))
                @if ($section === 'hero')
                <section wire:key="editor-{{ $sectionId }}" class="rounded-2xl bg-white p-6 shadow-sm" style="order: {{ $index }}">
                    <h2 class="font-bold text-slate-900">Hero</h2>
                    <div class="mt-4 space-y-4">
                        <input wire:model="{{ $fieldPrefix }}hero_title" maxlength="120" class="w-full rounded-xl border border-slate-200 px-4 py-3" placeholder="Page title">
                        @error($fieldPrefix.'hero_title') <p class="text-xs text-red-500">{{ $message }}</p> @enderror
                        <input wire:model="{{ $fieldPrefix }}hero_subtitle" maxlength="180" class="w-full rounded-xl border border-slate-200 px-4 py-3" placeholder="Subtitle">
                        <input wire:model="{{ $fieldPrefix }}hero_button" maxlength="40" class="w-full rounded-xl border border-slate-200 px-4 py-3" placeholder="Website button label">
                        <label class="block text-xs font-semibold text-slate-600">
                            Hero image
                            <input type="file" wire:model="{{ $isCopy ? 'sectionHeroImages.'.$sectionId : 'heroImage' }}" accept="image/jpeg,image/png,image/webp" class="mt-1 w-full rounded-xl border border-slate-200 p-2 text-sm">
                        </label>
                        @if ($sectionPage['hero_image'])
                            <img src="{{ app(CustomPageAssets::class)->url($business, $sectionPage['hero_image']) }}" alt="" class="h-40 w-full rounded-xl object-cover">
                        @endif
                    </div>
                </section>
                @endif

                @if ($section === 'about')
                <section wire:key="editor-{{ $sectionId }}" class="rounded-2xl bg-white p-6 shadow-sm" style="order: {{ $index }}">
                    <h2 class="font-bold text-slate-900">About</h2>
                    <label class="mt-4 block text-xs font-semibold text-slate-600">
                        About content
                        <textarea wire:model="{{ $fieldPrefix }}about" rows="6" maxlength="5000" class="mt-1 w-full rounded-xl border border-slate-200 p-4"></textarea>
                    </label>
                </section>
                @endif

                @if ($section === 'html')
                <section wire:key="editor-{{ $sectionId }}" class="rounded-2xl bg-white p-6 shadow-sm" style="order: {{ $index }}">
                    <h2 class="font-bold text-slate-900">Custom HTML</h2>
                    <label class="mt-5 block text-xs font-semibold text-slate-600">
                        HTML content
                        <textarea wire:model="{{ $fieldPrefix }}custom_html" rows="7" maxlength="10000" class="mt-1 w-full rounded-xl border border-slate-200 p-4 font-mono text-sm" placeholder="<h2>Our story</h2><p>...</p>"></textarea>
                        <span class="mt-1 block text-xs font-normal text-slate-500">Scripts, forms, styles, and event handlers are removed. Links are allowed.</span>
                    </label>
                </section>
                @endif

                @if ($section === 'divider')
                <section wire:key="editor-{{ $sectionId }}" class="rounded-2xl bg-white p-6 shadow-sm" data-builder-section="divider" style="order: {{ $index }}">
                    <h2 class="font-bold text-slate-900">Divider</h2>
                    <p class="mt-1 text-xs text-slate-500">A horizontal divider using your page's primary color.</p>
                    <hr aria-hidden="true" class="mt-6 border-t-2" style="border-color: {{ $page['primary_color'] }}">
                </section>
                @endif

                @if ($section === 'hours')
                <section wire:key="editor-{{ $sectionId }}" x-data="businessHours" class="rounded-2xl bg-white p-6 shadow-sm" style="order: {{ $index }}">
                    <h2 class="font-bold text-slate-900">Business hours</h2>
                    <p class="mt-1 text-xs text-slate-500">Choose opening and closing times, or enter custom hours.</p>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ($sectionPage['hours'] as $day => $hours)
                            <div>
                                <label class="block text-xs font-semibold text-slate-600">
                                    {{ $day }}
                                    <input wire:model="{{ $fieldPrefix }}hours.{{ $day }}" maxlength="80" placeholder="9:00 AM - 5:00 PM or Closed" class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2.5">
                                </label>
                                <button type="button" data-day="{{ $day }}" data-field="{{ $fieldPrefix }}hours.{{ $day }}" x-on:click="open($el.dataset.day, $el.dataset.field)" class="mt-1 text-xs font-semibold text-amber-700 hover:text-amber-900" aria-label="Choose {{ $day }} hours">
                                    Choose times
                                </button>
                            </div>
                        @endforeach
                    </div>
                    <dialog x-ref="hoursDialog" aria-labelledby="hours-dialog-title-{{ $sectionId }}" class="m-auto w-[95vw] max-w-md rounded-2xl bg-white p-6 shadow-xl backdrop:bg-slate-950/70">
                        <h3 id="hours-dialog-title-{{ $sectionId }}" class="font-bold text-slate-900" x-text="day + ' hours'"></h3>
                        <p x-show="customHours" class="mt-2 text-sm text-slate-600">Your current custom hours will be kept unless you apply new times.</p>
                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <label class="text-sm font-semibold text-slate-700">
                                Opens
                                <input type="time" x-model="opening" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2">
                            </label>
                            <label class="text-sm font-semibold text-slate-700">
                                Closes
                                <input type="time" x-model="closing" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2">
                            </label>
                        </div>
                        <div class="mt-6 flex flex-wrap justify-end gap-2">
                            <button type="button" x-on:click="setClosed()" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700">Set closed</button>
                            <button type="button" x-on:click="$refs.hoursDialog.close()" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700">Cancel</button>
                            <button type="button" x-on:click="apply()" x-bind:disabled="!opening || !closing" class="rounded-xl bg-amber-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-50">Apply times</button>
                        </div>
                    </dialog>
                </section>
                @endif

                @if ($section === 'videos')
                <section wire:key="editor-{{ $sectionId }}" class="rounded-2xl bg-white p-6 shadow-sm" data-builder-section="videos" style="order: {{ $index }}">
                    <h2 class="font-bold text-slate-900">Videos</h2>
                    <p class="mt-1 text-xs text-slate-500">Displays up to 3 YouTube videos saved in the business listing editor.</p>
                    @php
                        $videoUrls = app(\App\Services\YouTubeVideo::class)->embedUrls($business->youtube_videos);
                    @endphp
                    @if ($videoUrls)
                        <div class="mt-4 grid gap-3 sm:grid-cols-3">
                            @foreach ($videoUrls as $index => $videoUrl)
                                <div class="overflow-hidden rounded-xl bg-slate-100" wire:key="custom-page-video-{{ $sectionId }}-{{ $index }}">
                                    <template x-if="$store.cookieConsent.media">
                                        <iframe
                                            src="{{ $videoUrl }}"
                                            title="{{ $business->name }} video {{ $index + 1 }}"
                                            class="aspect-video w-full border-0"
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
                    @else
                        <p class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">No YouTube videos are added to this listing yet. The section will be hidden on the live page until videos are saved.</p>
                    @endif
                </section>
                @endif

                @if ($section === 'menus')
                <section wire:key="editor-{{ $sectionId }}" class="rounded-2xl bg-white p-6 shadow-sm" style="order: {{ $index }}">
                    <h2 class="font-bold text-slate-900">Menus</h2>
                    <p class="mt-1 text-xs text-slate-500">Upload up to 3 menus to display as images or PDF links.</p>
                    <div class="mt-4 space-y-3">
                        @foreach ($sectionPage['menus'] as $index => $menu)
                            <div class="flex items-center gap-3 rounded-xl border border-slate-200 p-3" wire:key="page-menu-{{ $sectionId }}-{{ $index }}">
                                <i class="fa-{{ strtolower(pathinfo($menu['path'], PATHINFO_EXTENSION)) === 'pdf' ? 'regular' : 'solid' }} fa-file{{ strtolower(pathinfo($menu['path'], PATHINFO_EXTENSION)) === 'pdf' ? '-pdf text-red-600' : '-image text-amber-600' }}"></i>
                                <span class="min-w-0 flex-1 truncate text-sm font-semibold text-slate-700">{{ $menu['name'] }}</span>
                                <a href="{{ app(CustomPageAssets::class)->url($business, $menu['path']) }}" target="_blank" rel="noopener noreferrer" class="text-xs font-bold text-amber-700">View</a>
                                <button type="button" wire:click="removeMenu({{ $index }}, {{ $isCopy ? "'".$sectionId."'" : 'null' }})" class="text-red-600" aria-label="Remove {{ $menu['name'] }}">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </div>
                        @endforeach
                    </div>
                    <input type="file" wire:model="{{ $isCopy ? 'sectionMenuUploads.'.$sectionId : 'menuUploads' }}" multiple accept="image/jpeg,image/png,image/webp,application/pdf" class="mt-4 w-full rounded-xl border border-slate-200 p-2 text-sm">
                    <p class="mt-1 text-xs text-slate-500">Up to 3 total menus. JPG, PNG, WebP or PDF, 8 MB each.</p>
                    @error('menuUploads') <p class="text-xs text-red-500">{{ $message }}</p> @enderror
                    @error('menuUploads.*') <p class="text-xs text-red-500">{{ $message }}</p> @enderror
                </section>
                @endif

                @if ($section === 'gallery')
                <section wire:key="editor-{{ $sectionId }}" class="rounded-2xl bg-white p-6 shadow-sm" style="order: {{ $index }}">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="font-bold text-slate-900">Gallery</h2>
                            <p class="mt-1 text-xs text-slate-500">Choose how visitors view your gallery photos.</p>
                        </div>
                        <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-semibold text-slate-700">
                            <input type="checkbox" wire:model.live="{{ $fieldPrefix }}gallery_lightbox" class="h-4 w-4 rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                            Enable carousel and lightbox
                        </label>
                    </div>
                    @error('page.gallery_lightbox') <p class="mt-2 text-xs text-red-500">{{ $message }}</p> @enderror
                    <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach ($sectionPage['gallery'] as $index => $image)
                            <div class="relative aspect-square overflow-hidden rounded-xl" wire:key="page-gallery-{{ $sectionId }}-{{ $index }}">
                                <img src="{{ app(CustomPageAssets::class)->url($business, $image) }}" alt="Gallery image {{ $index + 1 }}" class="h-full w-full object-cover">
                                <button type="button" wire:click="removeGalleryImage({{ $index }}, {{ $isCopy ? "'".$sectionId."'" : 'null' }})" class="absolute right-2 top-2 flex h-7 w-7 items-center justify-center rounded-full bg-white text-red-600 shadow" aria-label="Remove image">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>
                        @endforeach
                    </div>
                    <input type="file" wire:model="{{ $isCopy ? 'sectionGalleryUploads.'.$sectionId : 'galleryUploads' }}" multiple accept="image/jpeg,image/png,image/webp" class="mt-4 w-full rounded-xl border border-slate-200 p-2 text-sm">
                    <p class="mt-1 text-xs text-slate-500">Up to 8 images. JPG, PNG or WebP, 4 MB each.</p>
                    @error('galleryUploads') <p class="text-xs text-red-500">{{ $message }}</p> @enderror
                </section>
                @endif

                @if ($section === 'contact')
                    <section wire:key="editor-{{ $sectionId }}" class="rounded-2xl bg-white p-6 shadow-sm" data-builder-section="contact" style="order: {{ $index }}">
                        <h2 class="font-bold text-slate-900">Contact section</h2>
                        <p class="mt-1 text-xs text-slate-500">Uses the phone, website, and address from the business profile.</p>
                        <div class="mt-4 grid gap-2 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">
                            <span>{{ $business->phone ?: 'No phone number added' }}</span>
                            <span>{{ $business->website ?: 'No website added' }}</span>
                            <span>{{ collect([$business->streetAddress(), $business->location, $business->zip])->filter()->implode(', ') }}</span>
                        </div>
                    </section>
                @endif

                @if ($section === 'social')
                    <section wire:key="editor-{{ $sectionId }}" class="rounded-2xl bg-white p-6 shadow-sm" data-builder-section="social" style="order: {{ $index }}">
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

                @if ($section === 'reviews')
                    <section wire:key="editor-{{ $sectionId }}" class="rounded-2xl bg-white p-6 shadow-sm" data-builder-section="reviews" style="order: {{ $index }}">
                        <h2 class="font-bold text-slate-900">Reviews section</h2>
                        <p class="mt-1 text-xs text-slate-500">Displays the business rating and links to customer reviews automatically.</p>
                        @if ($business->reviews_count)
                            <p class="mt-4 font-bold text-slate-800">{{ number_format($business->reviews_avg_rating, 1) }} out of 5</p>
                        @else
                            <p class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">No reviews yet. The live page will show a placeholder until a review is published.</p>
                        @endif
                    </section>
                @endif
                @endforeach
            </div>

            <aside class="h-fit space-y-5 lg:sticky lg:top-6">
                <section class="rounded-2xl bg-white p-6 shadow-sm">
                    <h2 class="font-bold text-slate-900">Sections</h2>
                    <p class="mt-1 text-xs text-slate-500">Drag a handle to reorder sections, or use the arrow buttons.</p>
                    <div class="mt-4 space-y-2" wire:sort="moveSectionTo">
                        @foreach ($page['sections'] as $index => $sectionId)
                            @php($section = $page['section_types'][$sectionId] ?? $sectionId)
                            <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-3" wire:key="section-{{ $sectionId }}" wire:sort:item="{{ $sectionId }}">
                                <button type="button" wire:sort:handle class="cursor-grab touch-none text-slate-400 active:cursor-grabbing" aria-label="Drag to reorder {{ $section === 'html' ? 'Custom HTML' : $section }}">
                                    <i class="fa-solid fa-grip-vertical"></i>
                                </button>
                                <input type="checkbox" wire:model.live="page.enabled.{{ $sectionId }}" wire:sort:ignore aria-label="Show {{ $section === 'html' ? 'Custom HTML' : $section }} section" class="rounded border-slate-300 text-amber-600">
                                <span class="flex-1 text-sm font-semibold capitalize text-slate-700">{{ $section === 'html' ? 'Custom HTML' : $section }}</span>
                                <button type="button" wire:click="moveSection('{{ $sectionId }}', -1)" wire:sort:ignore @disabled($index === 0) class="text-slate-400 hover:text-slate-800 disabled:opacity-20" aria-label="Move {{ $section }} up">
                                    <i class="fa-solid fa-chevron-up"></i>
                                </button>
                                <button type="button" wire:click="moveSection('{{ $sectionId }}', 1)" wire:sort:ignore @disabled($index === count($page['sections']) - 1) class="text-slate-400 hover:text-slate-800 disabled:opacity-20" aria-label="Move {{ $section }} down">
                                    <i class="fa-solid fa-chevron-down"></i>
                                </button>
                                <button type="button" wire:click="removeSection('{{ $sectionId }}')" wire:sort:ignore class="text-red-600" aria-label="Remove {{ $section }} section">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </div>
                        @endforeach
                    </div>
                    <div x-data="{ sectionType: 'about' }" class="mt-4 flex gap-2">
                        <select x-model="sectionType" aria-label="Section type to add" class="min-w-0 flex-1 rounded-xl border border-slate-300 text-sm">
                            @foreach (CustomPageContent::SECTIONS as $type)
                                <option value="{{ $type }}">{{ $type === 'html' ? 'Custom HTML' : ucfirst($type) }}</option>
                            @endforeach
                        </select>
                        <button type="button" x-on:click="$wire.addSection(sectionType)" class="rounded-xl bg-slate-800 px-3 py-2 text-sm font-bold text-white">Add section</button>
                    </div>
                </section>

                <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" class="w-full rounded-xl border border-amber-600 px-5 py-3 font-bold text-amber-700 hover:bg-amber-50">
                    <span wire:loading.remove wire:target="saveDraft">Save draft</span>
                    <span wire:loading wire:target="saveDraft">Saving...</span>
                </button>
                <button type="button" wire:loading.attr="disabled" @click="previewOpen = true; $refs.previewDialog.showModal()" class="w-full rounded-xl border border-slate-300 px-5 py-3 font-bold text-slate-700 hover:bg-slate-50">Preview saved draft</button>
                <button type="submit" wire:loading.attr="disabled" class="w-full rounded-xl bg-amber-600 px-5 py-3 font-bold text-white shadow-lg shadow-amber-900/20 transition hover:bg-amber-500">
                    <span wire:loading.remove wire:target="save">Publish changes</span>
                    <span wire:loading wire:target="save">Publishing...</span>
                </button>
            </aside>
        </form>
    </main>
    <dialog x-ref="previewDialog" @close="previewOpen = false" class="m-auto w-[95vw] max-w-7xl rounded-2xl bg-slate-100 p-4 shadow-xl backdrop:bg-slate-950/70" aria-label="Custom page draft preview">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-slate-900">Saved draft preview</h2>
                <p class="text-xs text-slate-600">Save your draft to include the latest edits.</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="previewMode = 'desktop'" :aria-pressed="previewMode === 'desktop'" :class="previewMode === 'desktop' ? 'bg-slate-800 text-white' : 'bg-white text-slate-700'" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Desktop</button>
                <button type="button" @click="previewMode = 'mobile'" :aria-pressed="previewMode === 'mobile'" :class="previewMode === 'mobile' ? 'bg-slate-800 text-white' : 'bg-white text-slate-700'" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Mobile</button>
                <button type="button" @click="$refs.previewDialog.close()" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">Close</button>
            </div>
        </div>
        <template x-if="previewOpen">
            <iframe
                title="Custom page draft preview"
                :src="@js(route('businesses.custom-page.preview', $business)) + '?v=' + previewVersion"
                :class="previewMode === 'mobile' ? 'max-w-[390px]' : 'max-w-full'"
                class="mx-auto h-[75vh] w-full rounded-xl border border-slate-300 bg-white"
            ></iframe>
        </template>
    </dialog>
</div>
