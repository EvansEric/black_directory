<?php

use App\Models\Business;
use App\Models\User;
use App\Services\GoogleMapsEmbed;
use Livewire\Livewire;

function makeBusiness(array $overrides = []): Business
{
    return Business::create([
        'is_verified' => true,
        'user_id' => User::factory()->create()->id,
        'name' => 'Noir Coffee',
        'category' => 'Dining & Food',
        'location' => 'Atlanta, GA',
        'address' => '12 Main St',
        'zip' => '30303',
        'phone' => '555-0100',
        'description' => 'Fresh roasted coffee.',
        ...$overrides,
    ]);
}

it('shows business info and a map pin when a listing is opened', function () {
    config(['services.google_maps.key' => 'test-key']);

    $business = makeBusiness();

    Livewire::test('business-details-modal')
        ->call('open', $business->id)
        ->assertSee('Noir Coffee')
        ->assertSee('555-0100')
        ->assertSee('google.com/maps/embed/v1/place')
        ->assertSee('key=test-key', false)
        ->assertSee('Open in Google Maps');
});

it('keeps the full details modal reachable on short screens', function () {
    $business = makeBusiness();

    Livewire::test('business-details-modal')
        ->call('open', $business->id)
        ->assertSeeHtml('h-[calc(100dvh-2rem)]')
        ->assertSeeHtml('flex-col overflow-hidden')
        ->assertSeeHtml('max-w-6xl')
        ->assertSeeHtml('min-h-0 flex-1 grid-cols-1 overflow-y-auto lg:grid-cols-[3fr_2fr]')
        ->assertSeeHtml('h-72 bg-slate-100');
});

it('shows suite or apartment details in listings and map links', function () {
    $business = makeBusiness(['address_unit' => 'Suite 200']);

    Livewire::test('business-list')->assertSee('12 Main St, Suite 200');
    Livewire::test('business-details-modal')->call('open', $business->id)
        ->assertSee('12 Main St, Suite 200')
        ->assertSee('Suite+200', false);
    $this->get(route('businesses.show', $business))
        ->assertOk()->assertSee('12 Main St, Suite 200');

    expect((new GoogleMapsEmbed(null))->directionsUrl($business))->toContain('Suite+200');
});

it('falls back to a keyless embed when no API key is configured', function () {
    $business = makeBusiness();

    expect((new GoogleMapsEmbed(null))->embedUrl($business))
        ->toContain('output=embed')
        ->toContain('12+Main+St');
});

it('only shows the saved businesses control to logged in users', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertDontSee('Saved (', false);

    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Saved (', false);
});

it('shows the current plan in the user menu', function () {
    $this->get(route('home'))->assertDontSee('data-current-plan', false);

    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertSee('Current plan')
        ->assertSee('Free');
});

it('opens the details modal from the home page listing', function () {
    makeBusiness();

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('open-business-details', false);
});
