<?php

namespace App\Services;

use App\Models\Business;

class CustomPageContent
{
    public const DEFAULT_SECTIONS = ['hero', 'about', 'gallery', 'videos', 'menus', 'contact', 'hours', 'social', 'reviews', 'html'];

    public const SECTIONS = [...self::DEFAULT_SECTIONS, 'divider'];

    /** @return array<string, mixed> */
    public function defaults(Business $business): array
    {
        return [
            'primary_color' => '#17614d',
            'background_color' => '#f8fafc',
            'text_color' => '#0f172a',
            'hero_image' => null,
            'hero_title' => $business->name,
            'hero_subtitle' => $business->category,
            'hero_button' => 'Visit website',
            'about' => app(BusinessDescription::class)->plainText($business),
            'gallery' => $business->availableFoodPhotos(),
            'gallery_lightbox' => false,
            'menus' => [],
            'hours' => [
                'Monday' => '',
                'Tuesday' => '',
                'Wednesday' => '',
                'Thursday' => '',
                'Friday' => '',
                'Saturday' => '',
                'Sunday' => '',
            ],
            'custom_html' => '',
            'sections' => self::DEFAULT_SECTIONS,
            'section_types' => [],
            'section_content' => [],
            'enabled' => [
                'hero' => true,
                'about' => true,
                'gallery' => true,
                'videos' => true,
                'menus' => true,
                'contact' => true,
                'hours' => true,
                'social' => true,
                'reviews' => true,
                'html' => false,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function forBusiness(Business $business): array
    {
        return $this->resolve($business, $business->custom_page);
    }

    /** @return array<string, mixed> */
    public function forDraft(Business $business): array
    {
        return $this->resolve($business, $business->custom_page_draft ?? $business->custom_page);
    }

    /** @return array<string, mixed> */
    private function resolve(Business $business, mixed $saved): array
    {
        $defaults = $this->defaults($business);
        $saved = is_array($saved) ? $saved : [];
        $content = array_replace_recursive($defaults, $saved);

        foreach (['gallery', 'menus', 'sections'] as $key) {
            if (isset($saved[$key]) && is_array($saved[$key])) {
                $content[$key] = $saved[$key];
            }
        }

        $content['section_types'] = is_array($saved['section_types'] ?? null) ? $saved['section_types'] : [];
        $content['section_content'] = is_array($saved['section_content'] ?? null) ? $saved['section_content'] : [];
        $allowedSections = [...self::SECTIONS, ...array_keys($content['section_types'])];
        $savedSections = array_values(array_unique(array_intersect($content['sections'] ?? [], $allowedSections)));
        $content['sections'] = isset($saved['sections_version'])
            ? $savedSections
            : [...$savedSections, ...array_diff(self::DEFAULT_SECTIONS, $savedSections)];

        foreach ($content['section_types'] as $id => $type) {
            $content['section_content'][$id] = array_replace_recursive(
                $this->sectionDefaults($business),
                is_array($content['section_content'][$id] ?? null) ? $content['section_content'][$id] : [],
            );
            foreach (['gallery', 'menus'] as $key) {
                if (isset($saved['section_content'][$id][$key]) && is_array($saved['section_content'][$id][$key])) {
                    $content['section_content'][$id][$key] = $saved['section_content'][$id][$key];
                }
            }
        }

        return $content;
    }

    /** @return array<string, mixed> */
    public function sectionDefaults(Business $business): array
    {
        return array_intersect_key(
            [...$this->defaults($business), 'about' => '', 'gallery' => []],
            array_flip(['hero_image', 'hero_title', 'hero_subtitle', 'hero_button', 'about', 'gallery', 'gallery_lightbox', 'menus', 'hours', 'custom_html']),
        );
    }
}
