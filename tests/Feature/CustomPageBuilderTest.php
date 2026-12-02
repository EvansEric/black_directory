<?php

use App\Models\Business;
use App\Models\User;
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

it('publishes section order, colors, uploads, hours, and safe HTML', function () {
    Storage::fake('public');
    $business = customPageBusiness();

    Livewire::actingAs($business->user)
        ->test('pages::custom-page-editor', ['business' => $business])
        ->set('page.primary_color', '#123456')
        ->set('page.hero_title', 'A New Hero')
        ->set('page.about', 'Our new about copy.')
        ->set('page.custom_html', '<h2>Safe heading</h2><script>alert(1)</script><a href="javascript:alert(2)" onclick="alert(3)">Bad link</a>')
        ->set('page.hours.Monday', '9:00 AM - 6:00 PM')
        ->set('page.sections', ['hero', 'contact', 'about', 'gallery', 'hours', 'social', 'reviews', 'html'])
        ->set('page.enabled.html', true)
        ->set('heroImage', UploadedFile::fake()->image('hero.jpg'))
        ->set('galleryUploads', [UploadedFile::fake()->image('gallery.png')])
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toastr');

    $page = $business->fresh()->custom_page;

    expect($page['primary_color'])->toBe('#123456')
        ->and($page['sections'][1])->toBe('contact')
        ->and($page['hours']['Monday'])->toBe('9:00 AM - 6:00 PM')
        ->and($page['custom_html'])->toContain('<h2>Safe heading</h2>')
        ->and($page['custom_html'])->not->toContain('<script')
        ->and($page['custom_html'])->not->toContain('javascript:')
        ->and($page['custom_html'])->not->toContain('onclick');
    Storage::disk('public')->assertExists($page['hero_image']);
    Storage::disk('public')->assertExists($page['gallery']);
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
