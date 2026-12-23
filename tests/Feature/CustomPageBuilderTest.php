<?php

use App\Models\Business;
use App\Models\User;
use App\Services\CustomPageAssets;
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

it('provides time dialogs for each hours section while retaining custom hours', function () {
    $business = customPageBusiness(['custom_page' => ['hours' => ['Monday' => 'By appointment']]]);
    $editor = Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->assertSeeHtml('type="time"')
        ->assertSeeHtml('aria-label="Choose Monday hours"')
        ->assertSet('page.hours.Monday', 'By appointment')
        ->call('addSection', 'hours');
    $id = array_key_first($editor->get('page.section_types'));

    $editor->set("page.section_content.$id.hours.Monday", '10:00 PM - 2:00 AM')
        ->call('saveDraft')->assertHasNoErrors();

    expect($business->fresh()->custom_page_draft['hours']['Monday'])->toBe('By appointment')
        ->and($business->fresh()->custom_page_draft['section_content'][$id]['hours']['Monday'])->toBe('10:00 PM - 2:00 AM');
});

it('saves and reloads a draft without publishing, then publishes it', function () {
    $business = customPageBusiness(['custom_page' => ['hero_title' => 'Live title']]);

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->set('page.hero_title', 'Draft title')
        ->call('saveDraft')
        ->assertHasNoErrors()
        ->assertDispatched('toastr', message: 'Your draft has been saved.');

    expect($business->fresh()->custom_page['hero_title'])->toBe('Live title')
        ->and($business->fresh()->custom_page_draft['hero_title'])->toBe('Draft title');

    $this->get(route('business.link', $business->custom_slug))
        ->assertSee('Live title')->assertDontSee('Draft title');

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business->fresh()])
        ->assertSet('page.hero_title', 'Draft title')
        ->call('save')->assertHasNoErrors();

    expect($business->fresh()->custom_page_draft)->toBeNull();
    $this->get(route('business.link', $business->custom_slug))->assertSee('Draft title');
});

it('restricts saved draft previews and disables caching and analytics', function () {
    $business = customPageBusiness([
        'custom_page' => ['hero_title' => 'Live title'],
        'custom_page_draft' => ['hero_title' => 'Private title'],
    ]);
    $url = route('businesses.custom-page.preview', $business);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->actingAs($business->user)->get($url)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertSee('Private title')
        ->assertDontSee('Live title')
        ->assertDontSee('googletagmanager.com')
        ->assertDontSee('data-business-analytics');

    $business->update(['custom_page_draft' => null]);
    $this->get($url)->assertSee('Live title');
});

it('keeps draft uploads private until publishing and removes replaced files', function () {
    Storage::fake('local');
    Storage::fake('public');
    $business = customPageBusiness();

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->set('heroImage', UploadedFile::fake()->image('first.jpg'))
        ->call('saveDraft')->assertHasNoErrors();

    $first = $business->fresh()->custom_page_draft['hero_image'];
    Storage::disk('local')->assertExists($first);
    Storage::disk('public')->assertMissing($first);
    $assetUrl = app(CustomPageAssets::class)->url($business, $first);

    $this->get($assetUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->actingAs(User::factory()->create())->get($assetUrl)->assertForbidden();
    $this->actingAs($business->user);

    Livewire::test('pages::custom-page-editor', ['business' => $business->fresh()])
        ->set('heroImage', UploadedFile::fake()->image('second.jpg'))
        ->call('saveDraft')->assertHasNoErrors();

    $second = $business->fresh()->custom_page_draft['hero_image'];
    Storage::disk('local')->assertMissing($first);
    $this->get($assetUrl)->assertNotFound();

    Livewire::test('pages::custom-page-editor', ['business' => $business->fresh()])
        ->call('save')->assertHasNoErrors();

    $published = $business->fresh()->custom_page['hero_image'];
    Storage::disk('public')->assertExists($published);
    Storage::disk('local')->assertMissing($second);
    expect($published)->not->toBe($second);
});

it('cleans up copied files when publishing a draft fails', function () {
    Storage::fake('local');
    Storage::fake('public');
    $business = customPageBusiness(['custom_page' => ['hero_title' => 'Live title']]);
    $first = "businesses/custom-pages/{$business->id}/draft/gallery/first.jpg";
    $missing = "businesses/custom-pages/{$business->id}/draft/gallery/missing.jpg";
    Storage::disk('local')->put($first, 'image');
    $business->update(['custom_page_draft' => [
        'hero_title' => 'Draft title',
        'gallery' => [$first, $missing],
    ]]);

    expect(fn () => Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business->fresh()])
        ->call('save'))->toThrow(RuntimeException::class);

    expect($business->fresh()->custom_page['hero_title'])->toBe('Live title')
        ->and($business->fresh()->custom_page_draft['hero_title'])->toBe('Draft title');
    Storage::disk('public')->assertMissing("businesses/custom-pages/{$business->id}/published/gallery/first.jpg");
    Storage::disk('local')->assertExists($first);
});

it('publishes new assets to the configured public business image disk', function () {
    Storage::fake('local');
    Storage::fake('public');
    Storage::fake('s3');
    config()->set('filesystems.business_image_disk', 's3');
    $business = customPageBusiness();

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->set('heroImage', UploadedFile::fake()->image('hero.jpg'))
        ->call('save')->assertHasNoErrors();

    $path = $business->fresh()->custom_page['hero_image'];
    Storage::disk('s3')->assertExists($path);
    Storage::disk('public')->assertMissing($path);
    $this->get(route('business.link', $business->custom_slug))
        ->assertSee(Storage::disk('s3')->url($path), false);

    $business->fresh()->delete();
    Storage::disk('s3')->assertMissing($path);
});

it('removes private draft uploads when the business is deleted', function () {
    Storage::fake('local');
    Storage::fake('public');
    $business = customPageBusiness();
    $path = "businesses/custom-pages/{$business->id}/draft/hero/photo.jpg";
    Storage::disk('local')->put($path, 'image');
    $business->update(['custom_page_draft' => ['hero_image' => $path]]);

    $business->delete();

    Storage::disk('local')->assertMissing($path);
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

it('keeps section visibility changes in the editor until the draft is saved and published', function () {
    $business = customPageBusiness([
        'custom_page' => [
            'custom_html' => '<h2>Real-time HTML</h2>',
            'enabled' => ['html' => true],
        ],
    ]);

    $editor = Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->assertSeeHtml('wire:model="page.custom_html"')
        ->set('page.enabled.html', false)
        ->assertDontSeeHtml('wire:model="page.custom_html"');

    expect($business->fresh()->custom_page['enabled']['html'])->toBeTrue();
    $editor->call('saveDraft')->assertHasNoErrors();
    expect($business->fresh()->custom_page_draft['enabled']['html'])->toBeFalse();

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertSee('Real-time HTML');

    $editor->call('save')->assertHasNoErrors();
    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertDontSee('Real-time HTML');
});

it('saves gallery lightbox mode as a draft without changing the live page', function () {
    $business = customPageBusiness([
        'custom_page' => [
            'gallery' => ['businesses/custom-pages/gallery/photo.jpg'],
        ],
    ]);

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->assertSet('page.gallery_lightbox', false)
        ->set('page.gallery_lightbox', true)
        ->call('saveDraft')
        ->assertHasNoErrors();

    expect($business->fresh()->custom_page_draft['gallery_lightbox'])->toBeTrue();

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertDontSeeHtml('data-custom-gallery-lightbox');
});

it('saves section order from drag and arrow controls only when requested', function () {
    $business = customPageBusiness();

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->assertSeeHtml('wire:sort="moveSectionTo"')
        ->assertSeeHtml('style="order: 0"')
        ->call('moveSectionTo', 'reviews', 1)
        ->assertSet('page.sections.1', 'reviews')
        ->assertSeeHtml('data-builder-section="reviews" style="order: 1"')
        ->call('saveDraft')->assertHasNoErrors();

    expect($business->fresh()->custom_page)->toBeNull()
        ->and($business->fresh()->custom_page_draft['sections'][1])->toBe('reviews');

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business->fresh()])
        ->call('moveSection', 'reviews', 1)
        ->assertSet('page.sections.2', 'reviews')
        ->call('saveDraft')->assertHasNoErrors();

    expect($business->fresh()->custom_page_draft['sections'][2])->toBe('reviews');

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

it('adds reusable dividers without changing existing pages', function () {
    $business = customPageBusiness([
        'custom_page' => [
            'hero_title' => 'Original heading',
            'sections' => ['hero', 'about'],
        ],
    ]);

    expect(app(CustomPageContent::class)->forBusiness($business)['sections'])->not->toContain('divider');
    $this->get(route('business.link', $business->custom_slug))->assertDontSeeHtml('data-custom-page-divider');

    $editor = Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->assertSeeHtml('<option value="divider">Divider</option>')
        ->call('addSection', 'divider')
        ->call('addSection', 'divider');
    [$first, $second] = array_keys($editor->get('page.section_types'));

    $editor->call('moveSectionTo', $first, 1)
        ->set("page.enabled.$second", false)
        ->assertSeeHtml('data-builder-section="divider"')
        ->call('saveDraft')->assertHasNoErrors();

    $this->get(route('business.link', $business->custom_slug))->assertDontSeeHtml('data-custom-page-divider');
    $preview = $this->get(route('businesses.custom-page.preview', $business))
        ->assertSeeInOrder(['Original heading', 'data-custom-page-divider', 'Meet Custom Shop'], false);
    expect(substr_count($preview->getContent(), 'data-custom-page-divider'))->toBe(1);

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business->fresh()])
        ->assertSet('page.sections.1', $first)
        ->set("page.enabled.$second", true)
        ->call('save')->assertHasNoErrors();
    $published = $this->get(route('business.link', $business->custom_slug));
    expect(substr_count($published->getContent(), 'data-custom-page-divider'))->toBe(2);
});

it('adds independently editable sections and preserves their order and visibility through draft and publication', function () {
    $business = customPageBusiness(['custom_page' => ['about' => 'Original story']]);
    $editor = Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->call('addSection', 'about')
        ->call('addSection', 'about');

    $ids = array_keys($editor->get('page.section_types'));
    [$first, $second] = $ids;

    $editor->assertSeeHtml('wire:sort:item="'.$first.'"')
        ->set("page.section_content.$first.about", 'First new story')
        ->set("page.section_content.$second.about", 'Second new story')
        ->call('moveSectionTo', $second, 0)
        ->set("page.enabled.$first", false)
        ->call('saveDraft')->assertHasNoErrors();

    $this->get(route('business.link', $business->custom_slug))
        ->assertSee('Original story')->assertDontSee('Second new story');
    $this->get(route('businesses.custom-page.preview', $business))
        ->assertSeeInOrder(['Second new story', 'Original story'])
        ->assertDontSee('First new story');

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business->fresh()])
        ->assertSet('page.sections.0', $second)
        ->assertSet("page.section_content.$first.about", 'First new story')
        ->set("page.enabled.$first", true)
        ->call('moveSectionTo', $first, 2)
        ->call('moveSection', $first, -1)
        ->call('save')->assertHasNoErrors();

    $this->get(route('business.link', $business->custom_slug))
        ->assertSeeInOrder(['Second new story', 'First new story', 'Original story']);
});

it('keeps duplicate section uploads separate and cleans them up when removed', function () {
    Storage::fake('local');
    Storage::fake('public');
    $business = customPageBusiness();
    $editor = Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->call('addSection', 'gallery');
    $id = array_key_first($editor->get('page.section_types'));

    $editor->set("sectionGalleryUploads.$id", [UploadedFile::fake()->image('extra.jpg')])
        ->call('saveDraft')->assertHasNoErrors();
    $draftPath = $business->fresh()->custom_page_draft['section_content'][$id]['gallery'][0];
    Storage::disk('local')->assertExists($draftPath);
    $this->get(app(CustomPageAssets::class)->url($business, $draftPath))->assertOk();

    $editor->call('save')->assertHasNoErrors();
    $publishedPath = $business->fresh()->custom_page['section_content'][$id]['gallery'][0];
    Storage::disk('public')->assertExists($publishedPath);
    Storage::disk('local')->assertMissing($draftPath);

    $editor->call('removeSection', $id)->call('removeSection', 'gallery')
        ->call('save')->assertHasNoErrors();
    Storage::disk('public')->assertMissing($publishedPath);
    expect(app(CustomPageContent::class)->forBusiness($business->fresh())['sections'])->not->toContain('gallery', $id);
});

it('sanitizes and independently renders added HTML sections', function () {
    $business = customPageBusiness();
    $editor = Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->call('addSection', 'html');
    $id = array_key_first($editor->get('page.section_types'));
    $editor->set("page.section_content.$id.custom_html", '<h2>Independent HTML</h2><script>alert(1)</script>')
        ->call('saveDraft')->assertHasNoErrors();

    $this->get(route('businesses.custom-page.preview', $business))
        ->assertSee('Independent HTML')->assertDontSee('<script>alert(1)</script>', false);
    $editor->call('save')->assertHasNoErrors();
    $this->get(route('business.link', $business->custom_slug))
        ->assertSee('Independent HTML')->assertDontSee('<script>alert(1)</script>', false);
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
        ->call('saveDraft')->assertHasNoErrors();

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertSeeHtml('data-custom-page-videos');

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business->fresh()])
        ->assertSet('page.enabled.videos', false)
        ->call('save')->assertHasNoErrors();

    $this->get(route('business.link', $business->custom_slug))
        ->assertOk()
        ->assertDontSeeHtml('data-custom-page-videos');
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
