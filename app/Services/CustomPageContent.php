<?php

namespace App\Services;

use App\Models\Business;

class CustomPageContent
{
    public const SECTIONS = ['hero', 'about', 'gallery', 'videos', 'menus', 'contact', 'hours', 'social', 'reviews', 'html'];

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
            'sections' => self::SECTIONS,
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

        $allowedSections = self::SECTIONS;
        $savedSections = array_values(array_unique(array_intersect(
            $content['sections'] ?? [],
            $allowedSections
        )));
        $content['sections'] = [...$savedSections, ...array_diff($allowedSections, $savedSections)];

        if ($content['sections'] === []) {
            $content['sections'] = $defaults['sections'];
        }

        return $content;
    }
}
