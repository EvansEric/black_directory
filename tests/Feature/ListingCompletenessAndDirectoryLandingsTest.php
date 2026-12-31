<?php

use App\Models\Business;
use App\Models\User;
use App\Services\ListingCompleteness;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('shows actionable listing completion prompts to the owner', function () {
    $owner = User::factory()->create();
    $business = Business::create([
        'user_id' => $owner->id,
        'name' => 'New Local Shop',
        'category' => 'Retail & Fashion',
        'city' => 'Houston',
        'state' => 'TX',
        'location' => 'Houston, TX',
        'description' => '',
        'is_verified' => true,
    ]);

    $evaluation = app(ListingCompleteness::class)->evaluate($business);
    expect($evaluation['score'])->toBeLessThan(100)
        ->and(app(ListingCompleteness::class)->nextActions($business))->not->toBe([]);

    $this->actingAs($owner)
        ->get(route('profile'))
        ->assertOk()
        ->assertSee('Listing completeness')
        ->assertSee('data-completeness-action=', false)
        ->assertSee('Add a business image');

    Livewire::actingAs($owner)
        ->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->assertSet('editingBusinessId', $business->id);
});

it('serves indexed city and category landing pages and includes them in the sitemap', function () {
    Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Houston Cafe',
        'category' => 'Dining & Food',
        'city' => 'Houston',
        'state' => 'TX',
        'location' => 'Houston, TX',
        'description' => 'A neighborhood cafe.',
        'is_verified' => true,
    ]);

    $category = Str::slug('Dining & Food');
    $city = Str::slug('Houston');

    $this->get(route('directory.landing', ['category' => $category, 'city' => $city]))
        ->assertOk()
        ->assertSee('Dining & Food in Houston')
        ->assertSee('Houston Cafe')
        ->assertSee('content="index, follow, max-image-preview:large"', false)
        ->assertSee('Black-Owned Dining &amp; Food in Houston | Noir Directory', false);

    $this->get(route('directory.landing', ['category' => $category, 'city' => $city, 'search' => 'no-such-cafe']))
        ->assertOk()
        ->assertDontSee('Houston Cafe')
        ->assertSee('content="noindex, follow"', false);

    $this->get(route('directory.landing', ['category' => 'not-a-category', 'city' => $city]))
        ->assertNotFound();

    $this->get(route('sitemap.pages'))
        ->assertOk()
        ->assertSee(route('directory.landing', ['category' => $category, 'city' => $city]));
});

it('navigates between landing categories and returns to the directory when clearing categories', function () {
    Livewire::test('business-list', [
        'category' => 'Dining & Food',
        'location' => 'Houston',
        'landingCity' => 'Houston',
    ])->set('search', 'tax')
        ->set('hasPerk', true)
        ->call('selectCategory', 'Professional Services')
        ->assertRedirect(route('directory.landing', [
            'category' => 'professional-services',
            'city' => 'houston',
            'search' => 'tax',
            'perk' => 1,
        ]));

    Livewire::test('business-list', [
        'category' => 'Dining & Food',
        'location' => 'Houston',
        'landingCity' => 'Houston',
    ])->call('selectCategory', 'All')
        ->assertRedirect(route('home', ['location' => 'Houston']));

    Livewire::test('business-list', [
        'category' => 'Dining & Food',
        'location' => 'Houston',
        'landingCity' => 'Houston',
    ])->set('location', 'Dallas')
        ->call('selectCategory', 'Professional Services')
        ->assertRedirect(route('home', ['category' => 'Professional Services', 'location' => 'Dallas']));

    Livewire::test('business-list', [
        'category' => 'Dining & Food',
        'location' => 'Houston',
        'landingCity' => 'Houston',
    ])->call('resetFilters')->assertRedirect(route('home'));

    Livewire::test('business-list')
        ->call('selectCategory', 'Professional Services')
        ->assertSet('category', 'Professional Services')
        ->assertNoRedirect();

    Livewire::test('business-list', [
        'category' => 'Dining & Food',
        'location' => 'Houston',
        'landingCity' => 'Houston',
    ])->call('selectCategory', 'Invalid Category')->assertStatus(422);
});
