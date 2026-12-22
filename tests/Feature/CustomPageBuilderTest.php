<?php

use App\Models\Business;
use App\Models\User;
use App\Services\CustomPageContent;
use App\Services\CustomPageSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function customPageBusiness(array $overrides = []): Business
{
    return Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Custom Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A thoughtfully made local shop.',
        'website' => 'https://original.example.com',
        'phone' => '(404)555-0100',
        'custom_slug' => 'custom-shop',
        'is_verified' => true,
        'subscription_tier' => 'pro',
        'subscription_status' => 'active',
        'subscription_ends_at' => now()->addMonth(),
        ...$overrides,
    ]);
}

it('respects a saved empty or shortened gallery instead of restoring default photos', function (array $gallery) {
    $business = customPageBusiness([
        'category' => 'Dining & Food',
        'food_photos' => ['businesses/food/one.jpg', 'businesses/food/two.jpg'],
        'custom_page' => ['gallery' => $gallery],
    ]);

    expect(app(CustomPageContent::class)->forBusiness($business)['gallery'])->toBe($gallery);
})->with([
    'empty' => [[]],
    'shortened' => [['businesses/food/one.jpg']],
]);

it('renders a Pro custom link as a custom page instead of redirecting', function () {
    $business = customPageBusiness([
        'custom_page' => [
            'hero_title' => 'Welcome to Custom Shop',
            'hero_subtitle' => 'Made locally with care.',
            'about' => 'Our story starts in Atlanta.',
        ],
    ]);

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertSeeHtml('data-custom-business-page')
        ->assertSee('Welcome to Custom Shop')
        ->assertSee('Our story starts in Atlanta.')
        ->assertSee('https://original.example.com');
});

it('keeps Standard custom links as website redirects', function () {
    $business = customPageBusiness([
        'subscription_tier' => 'standard',
        'custom_page' => ['hero_title' => 'Should not appear'],
    ]);

    $this->get(route('business.link', $business->custom_slug))
        ->assertRedirect('https://original.example.com');
});

it('only lets the Pro business owner or an admin edit the custom page', function () {
    $business = customPageBusiness();
    $other = User::factory()->create();

    $this->get(route('businesses.custom-page.edit', $business))->assertRedirect(route('login'));
    $this->actingAs($other)->get(route('businesses.custom-page.edit', $business))->assertForbidden();
    $this->actingAs($business->user)->get(route('businesses.custom-page.edit', $business))
        ->assertOk()
        ->assertSee('Build Custom Shop');

    $business->update(['subscription_tier' => 'standard']);
    $this->actingAs($business->user)->get(route('businesses.custom-page.edit', $business))->assertForbidden();
});

it('publishes section order, colors, uploads, menus, hours, and safe HTML', function () {
    Storage::fake('public');
    $business = customPageBusiness();

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->assertSeeHtml('x-on:toastr="window.toastr.show($event.detail.message)"')
        ->set('page.primary_color', '#123456')
        ->set('page.hero_title', 'A New Hero')
        ->set('page.about', 'Our new about copy.')
        ->set('page.gallery_lightbox', true)
        ->set('page.custom_html', '<h2>Safe heading</h2><script>alert(1)</script><a href="javascript:alert(2)" onclick="alert(3)">Bad link</a>')
        ->set('page.hours.Monday', '9:00 AM - 6:00 PM')
        ->set('page.sections', ['hero', 'contact', 'about', 'gallery', 'videos', 'hours', 'social', 'reviews', 'html'])
        ->set('page.enabled.html', true)
        ->set('heroImage', UploadedFile::fake()->image('hero.jpg'))
        ->set('galleryUploads', [UploadedFile::fake()->image('gallery.png')])
        ->set('menuUploads', [
            UploadedFile::fake()->image('brunch-menu.jpg'),
            UploadedFile::fake()->create('dinner-menu.pdf', 100, 'application/pdf'),
        ])
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toastr', message: 'Your custom page has been published.');

    $page = $business->fresh()->custom_page;

    expect($page['primary_color'])->toBe('#123456')
        ->and($page['sections'][1])->toBe('contact')
        ->and($page['hours']['Monday'])->toBe('9:00 AM - 6:00 PM')
        ->and($page['gallery_lightbox'])->toBeTrue()
        ->and($page['menus'])->toHaveCount(2)
        ->and($page['menus'][0]['name'])->toBe('brunch-menu.jpg')
        ->and($page['custom_html'])->toContain('<h2>Safe heading</h2>')
        ->and($page['custom_html'])->not->toContain('<script')
        ->and($page['custom_html'])->not->toContain('javascript:')
        ->and($page['custom_html'])->not->toContain('onclick');
    Storage::disk('public')->assertExists($page['hero_image']);
    Storage::disk('public')->assertExists($page['gallery']);
    Storage::disk('public')->assertExists($page['menus'][0]['path']);
    Storage::disk('public')->assertExists($page['menus'][1]['path']);
});

it('does not show a success toast when the custom page is invalid', function () {
    $business = customPageBusiness();

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->set('page.hero_title', '')
        ->call('save')
        ->assertHasErrors(['page.hero_title'])
        ->assertNotDispatched('toastr');
});

it('rejects custom page asset paths not already attached to this business', function () {
    Storage::fake('public');
    $business = customPageBusiness([
        'custom_page' => [
            'gallery' => ['businesses/custom-pages/other/gallery/photo.jpg'],
            'menus' => [['name' => 'Owned menu', 'path' => 'businesses/custom-pages/other/menus/menu.pdf']],
        ],
    ]);
    $otherBusiness = customPageBusiness(['custom_slug' => 'other-shop']);
    $foreignPath = "businesses/custom-pages/{$otherBusiness->id}/gallery/private.jpg";
    Storage::disk('public')->put($foreignPath, 'foreign asset');

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->set('page.gallery', [$foreignPath])
        ->call('save')
        ->assertHasErrors(['page.gallery']);

    expect($business->fresh()->custom_page['gallery'])
        ->toBe(['businesses/custom-pages/other/gallery/photo.jpg']);
    Storage::disk('public')->assertExists($foreignPath);
});

it('renders the custom page gallery as a lightbox when enabled', function () {
    $business = customPageBusiness([
        'custom_page' => [
            'gallery' => [
                'businesses/custom-pages/gallery/one.jpg',
                'businesses/custom-pages/gallery/two.jpg',
            ],
            'gallery_lightbox' => true,
        ],
    ]);

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertSeeHtml('data-custom-gallery-lightbox')
        ->assertSeeHtml('data-custom-gallery-carousel')
        ->assertSeeHtml('data-custom-gallery-trigger')
        ->assertSeeHtml('data-custom-gallery-overlay')
        ->assertSeeHtml('aria-label="Previous photo"')
        ->assertSeeHtml('aria-label="Next photo"');
});

it('renders the custom page gallery as a static grid by default', function () {
    $business = customPageBusiness([
        'custom_page' => [
            'gallery' => ['businesses/custom-pages/gallery/one.jpg'],
        ],
    ]);

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertDontSeeHtml('data-custom-gallery-lightbox')
        ->assertDontSeeHtml('data-custom-gallery-trigger');
});

it('limits each custom page to three menus', function () {
    Storage::fake('public');
    $business = customPageBusiness();

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->set('menuUploads', [
            UploadedFile::fake()->image('one.jpg'),
            UploadedFile::fake()->image('two.jpg'),
            UploadedFile::fake()->image('three.jpg'),
            UploadedFile::fake()->image('four.jpg'),
        ])
        ->call('save')
        ->assertHasErrors(['menuUploads']);
});

it('updates section visibility in real time', function () {
    $business = customPageBusiness([
        'custom_page' => [
            'custom_html' => '<h2>Real-time HTML</h2>',
            'enabled' => ['html' => true],
        ],
    ]);

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->assertSeeHtml('wire:model="page.custom_html"')
        ->set('page.enabled.html', false)
        ->assertDispatched('custom-page-sections-updated', slug: 'custom-shop')
        ->assertDontSeeHtml('wire:model="page.custom_html"');

    expect($business->fresh()->custom_page['enabled']['html'])->toBeFalse();

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertDontSee('Real-time HTML');

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->set('page.enabled.html', true)
        ->assertDispatched('custom-page-sections-updated', slug: 'custom-shop');

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertSee('Real-time HTML');
});

it('updates gallery lightbox mode in real time', function () {
    $business = customPageBusiness([
        'custom_page' => [
            'gallery' => ['businesses/custom-pages/gallery/photo.jpg'],
        ],
    ]);

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->assertSet('page.gallery_lightbox', false)
        ->set('page.gallery_lightbox', true)
        ->assertDispatched('custom-page-sections-updated', slug: 'custom-shop');

    expect($business->fresh()->custom_page['gallery_lightbox'])->toBeTrue();

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertSeeHtml('data-custom-gallery-lightbox');
});

it('persists section order immediately from drag and arrow controls', function () {
    $business = customPageBusiness();

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->assertSeeHtml('wire:sort="moveSectionTo"')
        ->assertSeeHtml('style="order: 0"')
        ->call('moveSectionTo', 'reviews', 1)
        ->assertDispatched('custom-page-sections-updated', slug: 'custom-shop')
        ->assertSet('page.sections.1', 'reviews')
        ->assertSeeHtml('data-builder-section="reviews" style="order: 1"');

    expect($business->fresh()->custom_page['sections'][1])->toBe('reviews');

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business->fresh()])
        ->call('moveSection', 'reviews', 1)
        ->assertDispatched('custom-page-sections-updated', slug: 'custom-shop')
        ->assertSet('page.sections.2', 'reviews');

    expect($business->fresh()->custom_page['sections'][2])->toBe('reviews');

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business->fresh()])
        ->call('moveSectionTo', 'section-reviews', 4)
        ->assertSet('page.sections.4', 'reviews');

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business->fresh()])
        ->call('moveSectionTo', '"reviews"', 6)
        ->assertSet('page.sections.6', 'reviews');

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk();
});

it('renders uploaded menus on the public custom page', function () {
    $business = customPageBusiness([
        'custom_page' => [
            'menus' => [
                ['name' => 'Brunch Menu', 'path' => 'businesses/custom-pages/menus/brunch.jpg'],
                ['name' => 'Dinner Menu.pdf', 'path' => 'businesses/custom-pages/menus/dinner.pdf'],
            ],
            'sections' => ['hero', 'about', 'gallery', 'contact', 'hours', 'social', 'reviews', 'html'],
        ],
    ]);

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertSee('Menus')
        ->assertSee('Brunch Menu')
        ->assertSee('Dinner Menu.pdf')
        ->assertSee('businesses/custom-pages/menus/brunch.jpg');
});

it('shows enabled contact, social, and review sections in the builder and public page', function () {
    $business = customPageBusiness();

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->assertSeeHtml('data-builder-section="contact"')
        ->assertSeeHtml('data-builder-section="social"')
        ->assertSeeHtml('data-builder-section="reviews"');

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertSee('Contact us')
        ->assertSee('Social links coming soon.')
        ->assertSee('Reviews coming soon');
});

it('shows business YouTube videos as a configurable custom page section', function () {
    $business = customPageBusiness([
        'youtube_videos' => [
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'https://youtu.be/9bZkp7q19f0',
        ],
    ]);

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->assertSeeHtml('data-builder-section="videos"')
        ->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
        ->set('page.enabled.videos', false)
        ->assertDispatched('custom-page-sections-updated', slug: 'custom-shop');

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertDontSeeHtml('data-custom-page-videos');

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business->fresh()])
        ->set('page.enabled.videos', true);

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertSeeHtml('data-custom-page-videos')
        ->assertSee('youtube-nocookie.com/embed/9bZkp7q19f0', false);
});

it('sanitizes custom HTML while retaining safe links', function () {
    $html = app(CustomPageSanitizer::class)->sanitize(
        '<h2 class="bad">Hello</h2><p onclick="bad()">World</p><a href="https://example.com" style="color:red">Visit</a><img src=x onerror=bad()>'
    );

    expect($html)->toContain('<h2>Hello</h2>')
        ->and($html)->toContain('<a href="https://example.com" rel="noopener noreferrer" target="_blank">Visit</a>')
        ->and($html)->not->toContain('<img')
        ->and($html)->not->toContain('onclick')
        ->and($html)->not->toContain('style=');
});
