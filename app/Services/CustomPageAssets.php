<?php

namespace App\Services;

use App\Models\Business;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CustomPageAssets
{
    public function draftDisk(): string
    {
        $disk = config('filesystems.custom_page_draft_disk');

        if (laravel_cloud() && (! is_string($disk) || $disk === '' || in_array($disk, ['local', 'public'], true))) {
            throw new RuntimeException('Configure CUSTOM_PAGE_DRAFT_DISK as a private, persistent Laravel Cloud disk.');
        }

        return is_string($disk) && $disk !== '' ? $disk : 'local';
    }

    public function isDraftPath(Business $business, string $path): bool
    {
        return preg_match(
            '#^businesses/custom-pages/'.preg_quote((string) $business->id, '#').'/draft/(hero|gallery|menus)/[A-Za-z0-9._-]+$#',
            $path,
        ) === 1;
    }

    public function isPublishedPath(Business $business, string $path): bool
    {
        return preg_match(
            '#^businesses/custom-pages/'.preg_quote((string) $business->id, '#').'/(published/)?(hero|gallery|menus)/[A-Za-z0-9._-]+$#',
            $path,
        ) === 1;
    }

    private function isPersistentPublishedPath(Business $business, string $path): bool
    {
        return $this->isPublishedPath($business, $path)
            && str_starts_with($path, "businesses/custom-pages/{$business->id}/published/");
    }

    private function publishedDisk(): string
    {
        $disk = config('filesystems.business_image_disk');

        if (! is_string($disk) || $disk === '' || (laravel_cloud() && in_array($disk, ['local', 'public'], true))) {
            throw new RuntimeException('Configure BUSINESS_IMAGE_DISK as a public, persistent disk for published custom page uploads.');
        }

        return $disk;
    }

    /** @return list<string> */
    public function paths(mixed $page): array
    {
        if (! is_array($page)) {
            return [];
        }

        $paths = [
            $page['hero_image'] ?? null,
            ...(is_array($page['gallery'] ?? null) ? $page['gallery'] : []),
        ];

        foreach (is_array($page['menus'] ?? null) ? $page['menus'] : [] as $menu) {
            $paths[] = is_array($menu) ? ($menu['path'] ?? null) : null;
        }

        foreach (is_array($page['section_content'] ?? null) ? $page['section_content'] : [] as $section) {
            if (is_array($section)) {
                unset($section['section_content']);
                array_push($paths, ...$this->paths($section));
            }
        }

        return array_values(array_unique(array_filter($paths, fn (mixed $path): bool => is_string($path) && $path !== '')));
    }

    public function url(Business $business, string $path): string
    {
        if (! $this->isDraftPath($business, $path)) {
            if ($this->isPersistentPublishedPath($business, $path)) {
                return Storage::disk($this->publishedDisk())->url($path);
            }

            return asset('storage/'.$path);
        }

        return route('businesses.custom-page.draft-asset', [
            'business' => $business,
            'type' => basename(dirname($path)),
            'file' => basename($path),
        ]);
    }

    public function store(Business $business, UploadedFile $file, string $type): string
    {
        $path = $file->store("businesses/custom-pages/{$business->id}/draft/{$type}", $this->draftDisk());

        if (! is_string($path)) {
            throw new RuntimeException('The draft upload could not be stored.');
        }

        return $path;
    }

    /** @param list<string> $created */
    public function publish(Business $business, string $path, array &$created): string
    {
        if (! $this->isDraftPath($business, $path)) {
            return $path;
        }

        $target = str_replace("/{$business->id}/draft/", "/{$business->id}/published/", $path);
        $disk = Storage::disk($this->publishedDisk());
        if ($disk->exists($target)) {
            throw new RuntimeException('A published upload already exists at the target path.');
        }

        $stream = Storage::disk($this->draftDisk())->readStream($path);

        if (! is_resource($stream)) {
            throw new RuntimeException('A draft upload could not be read.');
        }

        try {
            $created[] = $target;
            if (! $disk->put($target, $stream)) {
                throw new RuntimeException('A draft upload could not be published.');
            }
        } finally {
            fclose($stream);
        }

        return $target;
    }

    /** @param list<string> $paths */
    public function deletePublishedPaths(Business $business, array $paths): void
    {
        $paths = array_values(array_filter($paths, fn (string $path): bool => $this->isPublishedPath($business, $path)));
        $persistent = array_values(array_filter($paths, fn (string $path): bool => $this->isPersistentPublishedPath($business, $path)));
        $legacy = array_values(array_diff($paths, $persistent));

        $groups = [['public', $legacy]];
        if ($persistent !== []) {
            $groups[] = [$this->publishedDisk(), $persistent];
        }

        foreach ($groups as [$disk, $diskPaths]) {
            if ($diskPaths !== [] && ! Storage::disk($disk)->delete($diskPaths)) {
                Log::warning('Could not delete custom page uploads.', ['business_id' => $business->id]);
            }
        }
    }

    /** @param list<string> $paths */
    public function deleteDraftPaths(Business $business, array $paths): void
    {
        $paths = array_values(array_filter($paths, fn (string $path): bool => $this->isDraftPath($business, $path)));

        if ($paths !== [] && ! Storage::disk($this->draftDisk())->delete($paths)) {
            Log::warning('Could not delete obsolete custom page draft uploads.', ['business_id' => $business->id]);
        }
    }
}
