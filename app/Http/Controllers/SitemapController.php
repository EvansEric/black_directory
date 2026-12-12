<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    private const PAGE_SIZE = 1000;

    public function index(): Response
    {
        $entries = [['loc' => route('sitemap.pages')]];
        $pages = (int) ceil(Business::query()->where(fn ($query) => $query->where('is_verified', true)->orWhere('is_claimed', false))->count() / self::PAGE_SIZE);

        for ($page = 1; $page <= $pages; $page++) {
            $entries[] = ['loc' => route('sitemap.businesses', $page)];
        }

        return response()->view('seo.sitemap', [
            'index' => true,
            'entries' => $entries,
        ])->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function pages(): Response
    {
        $entries = [];
        /** @var array<string, array{title: string, description: string}> $pages */
        $pages = config('seo.pages');

        foreach (array_keys($pages) as $name) {
            $entries[] = ['loc' => route($name)];
        }
        foreach (array_keys(config('collections')) as $slug) {
            $entries[] = ['loc' => route('collections.show', $slug)];
        }

        return response()->view('seo.sitemap', [
            'index' => false,
            'entries' => $entries,
        ])->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function businesses(int $page): Response
    {
        abort_if($page < 1, 404);

        $businesses = Business::query()->where(fn ($query) => $query->where('is_verified', true)->orWhere('is_claimed', false))->with('user')->orderBy('id')
            ->forPage($page, self::PAGE_SIZE)
            ->get([
                'id',
                'slug',
                'is_claimed',
                'user_id',
                'is_verified',
                'custom_slug',
                'subscription_tier',
                'subscription_status',
                'subscription_ends_at',
                'updated_at',
            ]);

        abort_if($businesses->isEmpty(), 404);

        $entries = $businesses->map(fn (Business $business): array => [
            'loc' => $this->primaryBusinessUrl($business),
            'lastmod' => $business->updated_at?->toAtomString(),
        ]);

        return response()->view('seo.sitemap', [
            'index' => false,
            'entries' => $entries,
        ])->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $disallow = [
            '/admin/',
            '/profile',
            '/settings',
            '/two-factor-challenge',
            '/subscriptions/',
            '/email/',
            '/reset-password/',
            '/auth/',
            '/places/',
            '/api/',
            '/businesses/*/custom-page/edit',
            '/businesses/*/reviews/create',
            '/businesses/*/claim',
        ];

        $rules = collect($disallow)->map(fn (string $path): string => "Disallow: {$path}")->implode("\n");

        return response("User-agent: *\nAllow: /\n{$rules}\n\nSitemap: ".route('sitemap.index')."\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    private function primaryBusinessUrl(Business $business): string
    {
        if ($business->is_verified && $business->custom_slug && $business->canAccessCustomPage()) {
            return route('business.link', $business->custom_slug);
        }

        return route('businesses.show', $business);
    }
}
