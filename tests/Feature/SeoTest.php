<?php

use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

function seoBusiness(array $attributes = []): Business
{
    return Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Neighborhood Coffee',
        'category' => 'Dining & Food',
        'city' => 'Atlanta',
        'state' => 'GA',
        'address' => '12 Main St',
        'zip' => '30303',
        'phone' => '555-0100',
        'latitude' => 33.749,
        'longitude' => -84.388,
        'description' => 'Locally roasted coffee and fresh pastries.',
        'is_verified' => true,
        ...$attributes,
    ]);
}

function seoGraph(string $html): array
{
    preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);

    return json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];
}

it('renders a dynamic social card only for public listings', function () {
    $business = seoBusiness(['name' => str_repeat('Wide W', 20)]);
    $this->get(route('businesses.show', $business))
        ->assertSee('<meta property="og:image" content="'.route('businesses.social-card', $business).'">', false);
    $response = $this->get(route('businesses.social-card', $business))->assertOk()->assertHeader('Content-Type', 'image/png');
    $image = getimagesizefromstring($response->getContent());
    expect($image[0])->toBe(1200)->and($image[1])->toBe(630);

    $business->update(['is_verified' => false]);
    $this->get(route('businesses.social-card', $business))->assertNotFound();
});

it('renders unique searchable metadata and social previews for public pages', function () {
    foreach (config('seo.pages') as $name => $metadata) {
        $response = $this->get(route($name));
        $response->assertOk()
            ->assertSee('<title>'.e($metadata['title']).'</title>', false)
            ->assertSee('<meta name="description" content="'.e($metadata['description']).'">', false)
            ->assertSee('<link rel="canonical" href="'.route($name).'">', false)
            ->assertSee('content="index, follow, max-image-preview:large"', false)
            ->assertSee('property="og:title"', false)
            ->assertSee('name="twitter:card"', false);

        expect(array_column(seoGraph($response->getContent()), '@type'))
            ->toContain('WebSite', 'Organization');

        $website = collect(seoGraph($response->getContent()))->firstWhere('@type', 'WebSite');
        expect($website['description'])->toContain('Black Owned Business Directory');
    }
});

it('identifies the app as a Black-owned business directory', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<title>Black Owned Business Directory | Noir Directory</title>', false)
        ->assertSee('<h1', false)
        ->assertSee('Black Owned Business Directory', false)
        ->assertSee(
            'Noir Directory is a Black Owned Business Directory helping you discover and support local',
            false
        );
});

it('canonicalizes tracking URLs and keeps real pagination independently indexable', function () {
    $this->get(route('home').'?utm_source=newsletter')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.route('home').'">', false)
        ->assertDontSee('utm_source=newsletter');

    $this->get(route('home').'?page=2&utm_source=newsletter')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.route('home').'?page=2">', false)
        ->assertSee(' - Page 2</title>', false)
        ->assertSee('content="index, follow, max-image-preview:large"', false);
});

it('keeps filtered and saved directory variants out of search indexes', function (string $query) {
    $this->get(route('home').'?'.$query)
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
        ->assertDontSee('application/ld+json');
})->with(['search=coffee', 'category=Insurance', 'saved=1', 'sortVal=name', 'miles=25']);

it('keeps account and password reset pages out of search indexes', function () {
    $this->get(route('password.reset', ['token' => 'private-token', 'email' => 'owner@example.test']))
        ->assertOk()
        ->assertSee('content="noindex, follow"', false)
        ->assertDontSee('rel="canonical"', false)
        ->assertDontSee('property="og:url"', false);

    $this->actingAs(User::factory()->create())->get(route('profile'))
        ->assertOk()
        ->assertSee('content="noindex, follow"', false);
});

it('publishes linked business profiles with accurate structured data and no fabricated ratings', function () {
    $business = seoBusiness(['rating' => 5, 'reviews_count' => 99]);

    $this->get(route('home'))->assertSee('href="'.route('businesses.show', $business).'"', false);

    $response = $this->get(route('businesses.show', $business));
    $response->assertOk()
        ->assertSee($business->description)
        ->assertDontSee('Not yet rated')
        ->assertSee('href="'.route('reviews.index', $business).'"', false)
        ->assertSee('<link rel="canonical" href="'.route('businesses.show', $business).'">', false);

    $schema = collect(seoGraph($response->getContent()))->firstWhere('@type', 'LocalBusiness');

    expect($schema['name'])->toBe($business->name)
        ->and($schema['address']['streetAddress'])->toBe('12 Main St')
        ->and($schema['address']['addressLocality'])->toBe('Atlanta')
        ->and($schema['geo']['latitude'])->toBe(33.749)
        ->and($schema)->not->toHaveKey('aggregateRating');

    $breadcrumbs = collect(seoGraph($response->getContent()))->firstWhere('@type', 'BreadcrumbList');
    expect($breadcrumbs['itemListElement'][1]['item'])
        ->toBe(route('home', ['category' => $business->category]));
    foreach ($breadcrumbs['itemListElement'] as $item) {
        expect($item)->toHaveKey('item');
    }

    $reviewResponse = $this->get(route('reviews.index', $business));
    $reviewResponse
        ->assertOk()
        ->assertSee('<title>Reviews for '.$business->name.' | Noir Directory</title>', false);
    $reviewBreadcrumbs = collect(seoGraph($reviewResponse->getContent()))
        ->firstWhere('@type', 'BreadcrumbList');
    foreach ($reviewBreadcrumbs['itemListElement'] as $item) {
        expect($item)->toHaveKey('item');
    }
});

it('includes suite details in the structured business address', function () {
    $business = seoBusiness(['address_unit' => 'Suite 200']);
    $response = $this->get(route('businesses.show', $business))->assertOk();
    $schema = collect(seoGraph($response->getContent()))->firstWhere('@type', 'LocalBusiness');

    expect($schema['address']['streetAddress'])->toBe('12 Main St, Suite 200');
});

it('indexes Pro custom pages as the primary business landing page', function () {
    $business = seoBusiness([
        'custom_slug' => 'neighborhood-coffee',
        'custom_page' => [
            'hero_title' => 'Fresh Coffee in Atlanta',
            'hero_subtitle' => 'Local coffee, roasted with care.',
        ],
        'subscription_tier' => 'pro',
        'subscription_status' => 'active',
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $customUrl = route('business.link', $business->custom_slug);

    $this->get($customUrl)
        ->assertOk()
        ->assertSee('<title>Fresh Coffee in Atlanta | '.$business->name.'</title>', false)
        ->assertSee('<link rel="canonical" href="'.$customUrl.'">', false)
        ->assertSee('content="index, follow, max-image-preview:large"', false)
        ->assertSee('application/ld+json');

    $this->get(route('businesses.show', $business))
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.$customUrl.'">', false);

    $sitemap = simplexml_load_string($this->get(route('sitemap.businesses', 1))->assertOk()->getContent());
    expect((string) $sitemap->url->loc)->toBe($customUrl);
});

it('uses the public business image disk for custom page social preview images', function () {
    config()->set('filesystems.business_image_disk', 'social-images');
    Storage::fake('social-images', ['url' => 'https://images.example.test']);
    $business = seoBusiness([
        'custom_slug' => 'coffee-preview',
        'subscription_tier' => 'pro',
        'subscription_status' => 'active',
        'subscription_ends_at' => now()->addMonth(),
    ]);
    $path = "businesses/custom-pages/{$business->id}/published/hero/coffee.jpg";
    $business->update(['custom_page' => ['hero_image' => $path]]);

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertSee('<meta property="og:image" content="https://images.example.test/'.$path.'">', false);
});

it('does not publish unverified profiles even to their owners', function () {
    $business = seoBusiness(['is_verified' => false]);

    $this->get(route('businesses.show', $business))->assertNotFound();
    $this->actingAs($business->user)->get(route('businesses.show', $business))->assertNotFound();
    $this->get(route('reviews.index', $business))->assertNotFound();
});

it('escapes business content in metadata and JSON while preserving paid feature restrictions', function () {
    $business = seoBusiness([
        'name' => 'Coffee </script><script>alert("x")</script>',
        'description' => 'Fresh </script><script>alert("x")</script>',
        'website' => 'https://coffee.example',
        'instagram_url' => 'https://instagram.com/coffee',
        'image' => 'businesses/coffee.jpg',
    ]);

    $response = $this->get(route('businesses.show', $business));
    $response->assertOk()->assertDontSee('<script>alert("x")</script>', false);
    $schema = collect(seoGraph($response->getContent()))->firstWhere('@type', 'LocalBusiness');
    expect($schema['name'])->toBe($business->name)
        ->and($schema)->not->toHaveKey('sameAs')
        ->and($schema['image'])->toContain('businesses/coffee.jpg');

    $business->update(['subscription_tier' => 'standard']);
    $response = $this->get(route('businesses.show', $business))->assertOk();
    $schema = collect(seoGraph($response->getContent()))->firstWhere('@type', 'LocalBusiness');
    expect($schema['sameAs'])->toContain($business->website, $business->instagram_url)
        ->and($schema['image'])->toContain('businesses/coffee.jpg');
});

it('serves valid discoverable sitemaps containing only public verified listings', function () {
    $verified = seoBusiness();
    $pending = seoBusiness(['is_verified' => false]);
    $unclaimed = seoBusiness(['is_claimed' => false]);

    $this->get('/robots.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('Sitemap: '.route('sitemap.index'))
        ->assertSee('Disallow: /admin/')
        ->assertSee('Disallow: /businesses/*/custom-page/edit');

    $response = $this->get(route('sitemap.index'))->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $index = simplexml_load_string($response->getContent());
    expect($index->getName())->toBe('sitemapindex')
        ->and((string) $index->sitemap[0]->loc)->toBe(route('sitemap.pages'))
        ->and((string) $index->sitemap[1]->loc)->toBe(route('sitemap.businesses', 1));

    $response = $this->get(route('sitemap.pages'))->assertOk();
    $pages = simplexml_load_string($response->getContent());
    expect($pages->url)->toHaveCount(count(config('seo.pages')) + count(config('collections')) + 1);
    $response->assertDontSee('/profile')->assertDontSee('/admin/');

    $response = $this->get(route('sitemap.businesses', 1))->assertOk();
    $urls = simplexml_load_string($response->getContent());
    expect($urls->url)->toHaveCount(1)
        ->and((string) $urls->url[0]->loc)->toBe(route('businesses.show', $verified));
    $response->assertDontSee(route('businesses.show', $pending))
        ->assertDontSee(route('businesses.show', $unclaimed));

    $this->get(route('sitemap.businesses', 2))->assertNotFound();
    $this->get('/sitemaps/businesses/0.xml')->assertNotFound();
});

it('splits business sitemaps into batches without dropping listings', function () {
    $owner = User::factory()->create();
    $timestamp = now();
    Business::query()->insert(array_map(fn (int $index): array => [
        'user_id' => $owner->id,
        'name' => "Business $index",
        'slug' => "business-$index",
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'Local shop.',
        'is_verified' => true,
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ], range(1, 1001)));

    $index = simplexml_load_string($this->get(route('sitemap.index'))->assertOk()->getContent());
    expect($index->sitemap)->toHaveCount(3);

    $first = simplexml_load_string($this->get(route('sitemap.businesses', 1))->assertOk()->getContent());
    $second = simplexml_load_string($this->get(route('sitemap.businesses', 2))->assertOk()->getContent());

    expect($first->url)->toHaveCount(1000)
        ->and($second->url)->toHaveCount(1)
        ->and((string) $second->url[0]->loc)->toBe(route('businesses.show', Business::query()->latest('id')->firstOrFail()));
});
