<?php

namespace App\Services;

use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SeoMetadata
{
    /** @return array{title: string, description: string, canonical: ?string, robots: string, image: string, type: string, structuredData: array<string, mixed>} */
    public function forRequest(Request $request, ?string $title = null, ?Business $business = null): array
    {
        $page = config('seo.pages.'.$request->route()?->getName());
        $business ??= $request->route('business') instanceof Business ? $request->route('business') : null;
        $public = is_array($page);
        $description = $page['description'] ?? config('seo.description');
        $title = $page['title'] ?? $title ?? config('seo.name');
        $type = 'website';
        $image = asset(config('seo.image'));
        $canonical = $request->url();
        $schema = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => route('home').'#organization',
                    'name' => config('seo.name'),
                    'description' => config('seo.description'),
                    'url' => route('home'),
                ],
                [
                    '@type' => 'WebSite',
                    '@id' => route('home').'#website',
                    'name' => config('seo.name'),
                    'description' => config('seo.description'),
                    'url' => route('home'),
                    'inLanguage' => app()->getLocale(),
                    'publisher' => ['@id' => route('home').'#organization'],
                ],
            ],
        ];

        if ($request->routeIs('collections.show')) {
            $collection = config('collections')[$request->route('slug')] ?? null;
            if (is_array($collection)) {
                $public = true;
                $title = $collection['title'].' | Noir Directory';
                $description = $collection['description'];
            }
        }

        if ($request->routeIs('directory.landing')) {
            $category = collect(Business::CATEGORIES)
                ->first(fn (string $value): bool => Str::slug($value) === (string) $request->route('category'));
            $city = $this->landingCity((string) $request->route('city'));

            if ($category !== null && $city !== null) {
                $public = true;
                $title = "Black-Owned {$category} in {$city} | Noir Directory";
                $description = "Discover verified and seeded Black-owned {$category} businesses in {$city} on Noir Directory.";
                $schema['@graph'][] = [
                    '@type' => 'BreadcrumbList',
                    '@id' => $request->url().'#breadcrumb',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => config('seo.name'), 'item' => route('home')],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => $category, 'item' => route('home', ['category' => $category])],
                        ['@type' => 'ListItem', 'position' => 3, 'name' => "{$category} in {$city}", 'item' => $request->url()],
                    ],
                ];
            }
        }

        if ($business instanceof Business && $business->isPubliclyVisible() && $request->routeIs('businesses.show', 'reviews.index', 'business.link')) {
            $public = true;
            $type = 'business.business';
            $description = Str::limit(app(BusinessDescription::class)->plainText($business), 155);

            if ($business->canAccessLogo() && ($businessImageUrl = $business->imageUrl()) !== null) {
                $image = $businessImageUrl;
            }

            if ($request->routeIs('reviews.index')) {
                $title = "Reviews for {$business->name} | Noir Directory";
                $description = "Read customer reviews for {$business->name} in {$business->location}.";
            } elseif ($request->routeIs('business.link')) {
                $customPage = app(CustomPageContent::class)->forBusiness($business);
                $title = trim((string) ($customPage['hero_title'] ?: $business->name)).' | '.$business->name;
                $description = Str::limit(
                    (string) ($customPage['hero_subtitle'] ?: $customPage['about'] ?: $description),
                    155
                );
                if (filled($customPage['hero_image'] ?? null)) {
                    $image = app(CustomPageAssets::class)->url($business, $customPage['hero_image']);
                }
            } else {
                $title = "{$business->name} | {$business->category} in {$business->location} | Noir Directory";
                if ($business->is_verified && $business->custom_slug && $business->canAccessCustomPage()) {
                    $canonical = route('business.link', $business->custom_slug);
                }
            }

            if ($request->routeIs('businesses.show', 'business.link')) {
                $schema['@graph'][] = $this->businessSchema($business, $description, $image);
            }

            $schema['@graph'][] = $this->businessBreadcrumbSchema($request, $business);
        }

        $pageNumber = filter_var($request->query('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
        if ($pageNumber !== false) {
            $canonical .= '?page='.$pageNumber;
            $title .= ' - Page '.$pageNumber;
        }

        $schema['@graph'][] = [
            '@type' => 'WebPage',
            '@id' => $request->url().'#webpage',
            'url' => $canonical,
            'name' => $title,
            'description' => $description,
            'isPartOf' => ['@id' => route('home').'#website'],
            'about' => isset($business)
                ? ['@id' => route('businesses.show', $business).'#business']
                : null,
            'primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $image],
        ];

        $schema['@graph'] = array_map(
            fn (array $item): array => array_filter($item, fn (mixed $value): bool => $value !== null),
            $schema['@graph']
        );

        $filtered = $request->routeIs('home', 'collections.show', 'directory.landing') && $request->hasAny([
            'search', 'location', 'category', 'sortVal', 'parking', 'miles', 'insurance', 'saved', 'perk', 'video',
        ]);

        $socialImage = $image;
        if ($business instanceof Business && $business->isPubliclyVisible() && $request->routeIs('businesses.show', 'reviews.index')) {
            $socialImage = route('businesses.social-card', $business);
        }

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $public ? $canonical : null,
            'robots' => $public && ! $filtered ? 'index, follow, max-image-preview:large' : 'noindex, follow',
            'image' => $socialImage,
            'type' => $type,
            'structuredData' => $public && ! $filtered ? $schema : [],
        ];
    }

    /** @return array<string, mixed> */
    private function businessSchema(Business $business, string $description, string $image): array
    {
        $url = $business->is_verified && $business->custom_slug && $business->canAccessCustomPage()
            ? route('business.link', $business->custom_slug)
            : route('businesses.show', $business);
        $schema = [
            '@type' => 'LocalBusiness',
            '@id' => route('businesses.show', $business).'#business',
            'url' => $url,
            'name' => $business->name,
            'description' => $description,
            'image' => $image,
        ];

        if (filled($business->phone)) {
            $schema['telephone'] = $business->phone;
        }

        $address = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $business->streetAddress(),
            'addressLocality' => $business->city,
            'addressRegion' => $business->state,
            'postalCode' => $business->zip,
        ], fn ($value) => filled($value));

        if (count($address) > 1) {
            $schema['address'] = $address;
        }

        if ($business->latitude !== null && $business->longitude !== null) {
            $schema['geo'] = [
                '@type' => 'GeoCoordinates',
                'latitude' => $business->latitude,
                'longitude' => $business->longitude,
            ];
        }

        $reviewCount = (int) $business->reviews_count;
        $reviewRating = $business->reviews_avg_rating;
        if ($reviewCount > 0 && $reviewRating !== null) {
            $schema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => (float) $reviewRating,
                'reviewCount' => $reviewCount,
                'bestRating' => 5,
                'worstRating' => 1,
            ];
        }

        $links = collect($business->availableSocialLinks())->pluck('url')->all();
        if ($business->websiteLink()) {
            $links[] = $business->website;
        }
        if ($links !== []) {
            $schema['sameAs'] = $links;
        }

        return $schema;
    }

    private function landingCity(string $citySlug): ?string
    {
        return Business::query()
            ->publiclyVisible()
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->get(['city'])
            ->pluck('city')
            ->unique()
            ->first(fn (string $value): bool => Str::slug($value) === $citySlug);
    }

    /** @return array<string, mixed> */
    private function businessBreadcrumbSchema(Request $request, Business $business): array
    {
        $items = [
            ['@type' => 'ListItem', 'position' => 1, 'name' => config('seo.name'), 'item' => route('home')],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => $business->category,
                'item' => route('home', ['category' => $business->category]),
            ],
        ];

        if ($request->routeIs('reviews.index')) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => 3,
                'name' => $business->name,
                'item' => route('businesses.show', $business),
            ];
            $items[] = ['@type' => 'ListItem', 'position' => 4, 'name' => 'Reviews', 'item' => $request->url()];
        } else {
            $items[] = [
                '@type' => 'ListItem',
                'position' => 3,
                'name' => $business->name,
                'item' => $request->url(),
            ];
        }

        return [
            '@type' => 'BreadcrumbList',
            '@id' => $request->url().'#breadcrumb',
            'itemListElement' => $items,
        ];
    }
}
