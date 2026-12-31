<?php

use App\Models\Business;
use App\Models\User;
use App\Services\Geocoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Atlanta is the visitor; Decatur is ~6 mi away, Macon ~80 mi, Chicago ~590 mi.
function nearbyListing(string $name, ?float $lat, ?float $lng): Business
{
    return Business::create([
        'is_verified' => true,
        'user_id' => User::factory()->create()->id, 'name' => $name, 'category' => 'Retail & Fashion',
        'location' => 'Somewhere, GA', 'description' => 'x', 'latitude' => $lat, 'longitude' => $lng,
    ]);
}

beforeEach(function () {
    nearbyListing('Chicago Shop', 41.8781, -87.6298);
    nearbyListing('Macon Shop', 32.8407, -83.6324);
    nearbyListing('Decatur Shop', 33.7748, -84.2963);
    nearbyListing('Unknown Shop', null, null);
});

it('keeps featured listings first and sorts by distance once the visitor shares their location', function () {
    Business::where('name', 'Chicago Shop')->update(['subscription_tier' => 'pro']);

    Livewire::test('business-list')
        ->call('setLocation', 33.7490, -84.3880)
        ->assertSet('sortVal', 'featured')
        ->assertSet('distance', 'any')
        ->assertSeeInOrder(['Chicago Shop', 'Decatur Shop', 'Macon Shop', 'Unknown Shop'])
        ->assertSeeHtml('data-distance-badge');
});

it('shows featured listings before closer businesses for location and zip searches', function () {
    Business::where('name', 'Decatur Shop')->update(['featured' => true]);
    Business::where('name', 'Macon Shop')->update(['subscription_tier' => 'pro']);

    Livewire::test('business-list')
        ->call('setLocation', 33.7490, -84.3880)
        ->set('distance', '100')
        ->assertSeeInOrder(['Macon Shop', 'Decatur Shop']);

    $this->mock(Geocoder::class)->shouldReceive('coordinatesForZip')->with('30301')
        ->andReturn(['latitude' => 33.7490, 'longitude' => -84.3880]);

    Livewire::test('business-list')
        ->set('distance', '100')
        ->set('location', '30301')
        ->assertSet('sortVal', 'featured')
        ->assertSeeInOrder(['Macon Shop', 'Decatur Shop']);
});

it('shows all distances to a guest after sharing their location', function () {
    nearbyListing('Unverified Shop', 33.75, -84.39)->update(['is_verified' => false]);

    Livewire::test('business-list')
        ->call('setLocation', 33.7490, -84.3880)
        ->assertSee('Decatur Shop')
        ->assertSee('Macon Shop')
        ->assertSee('Chicago Shop')
        ->assertSee('Unknown Shop')
        ->assertDontSee('Unverified Shop')
        ->assertSet('distance', 'any')
        ->assertSeeHtml('data-distance-badge');
});

it('uses browser coordinates instead of a stale location text filter', function () {
    nearbyListing('Midtown Shop', 33.7800, -84.3830);

    Livewire::test('business-list')
        ->set('location', 'Houston')
        ->call('setLocation', 33.7490, -84.3880)
        ->assertSet('location', '')
        ->set('distance', '5')
        ->assertSee('Midtown Shop')
        ->assertDontSee('Macon Shop');
});

it('filters by distance in miles', function () {
    Livewire::test('business-list')
        ->call('setLocation', 33.7490, -84.3880)
        ->set('distance', '10')
        ->assertSee('Decatur Shop')
        ->assertDontSee('Macon Shop')
        ->assertDontSee('Chicago Shop')
        ->assertDontSee('Unknown Shop')
        ->set('distance', '100')
        ->assertSee('Macon Shop')
        ->assertDontSee('Chicago Shop')
        ->set('distance', 'any')
        ->assertSee('Chicago Shop');
});

it('shows only filtered businesses with coordinates in map view and keeps list view available', function () {
    Livewire::test('business-list')
        ->call('showMap')
        ->assertSet('displayMode', 'map')
        ->assertSeeHtml('data-directory-map')
        ->assertSeeHtml('data-map-marker-count="3"')
        ->call('setLocation', 33.7490, -84.3880)
        ->set('distance', '10')
        ->assertSeeHtml('data-map-marker-count="1"')
        ->assertSee('Decatur Shop')
        ->assertDontSee('Macon Shop')
        ->call('showList')
        ->assertSet('displayMode', 'list')
        ->assertDontSeeHtml('data-directory-map')
        ->assertSeeHtml('data-directory-view="list"');
});

it('shows matching businesses beyond the current page within map bounds', function () {
    foreach (range(1, 7) as $number) {
        nearbyListing("Decatur Business {$number}", 33.77, -84.29);
    }

    Livewire::test('business-list')
        ->call('showMap')
        ->call('setMapBounds', 33.7, -84.4, 33.9, -84.2)
        ->assertSeeHtml('data-map-marker-count="8"')
        ->assertSee('Decatur Business 1')
        ->assertDontSee('Chicago Shop')
        ->assertDontSee('Macon Shop')
        ->call('setMapBounds', 91, -84, 92, -83)
        ->assertStatus(422);
});

it('defaults guests to any distance and allows them to choose 5 miles', function () {
    nearbyListing('Midtown Shop', 33.7800, -84.3830);

    Livewire::test('business-list')
        ->assertSet('distance', 'any')
        ->assertSee('Chicago Shop')
        ->call('setLocation', 33.7490, -84.3880)
        ->assertSet('distance', 'any')
        ->assertSee('Chicago Shop')
        ->set('distance', '5')
        ->assertSee('Midtown Shop')
        ->assertDontSee('Decatur Shop')
        ->assertDontSee('Chicago Shop');
});

it('keeps any distance for signed-in users who share their location', function () {
    Livewire::actingAs(User::factory()->create())
        ->test('business-list')
        ->call('setLocation', 33.7490, -84.3880)
        ->assertSet('distance', 'any')
        ->assertSee('Chicago Shop');
});

it('shows no distances without a location and ignores bad coordinates', function () {
    Livewire::test('business-list')
        ->assertDontSeeHtml('data-distance-badge')
        ->call('setLocation', 123.0, 400.0)
        ->assertSet('userLat', null)
        ->assertSet('sortVal', 'featured');
});

it('clears the location and distance filter', function () {
    Livewire::test('business-list')
        ->call('setLocation', 33.7490, -84.3880)
        ->set('distance', '10')
        ->call('clearLocation')
        ->assertSet('userLat', null)
        ->assertSet('distance', 'any')
        ->assertSet('sortVal', 'featured');
});

it('keeps a chosen sort when location is shared and resets distance on filter reset', function () {
    Livewire::test('business-list')
        ->set('sortVal', 'name')
        ->call('setLocation', 33.7490, -84.3880)
        ->assertSet('sortVal', 'name')
        ->set('distance', '25')
        ->call('resetFilters')
        ->assertSet('distance', 'any');
});

it('geocodes an address through nominatim', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::sequence()
        ->push([['lat' => '33.749', 'lon' => '-84.388']])
        ->push([])]);

    $coords = (new Geocoder(true))->geocode('Atlanta, GA');

    expect($coords)->toBe(['latitude' => 33.749, 'longitude' => -84.388]);
    expect((new Geocoder(false))->geocode('Atlanta, GA'))->toBeNull();

    expect((new Geocoder(true))->geocode('Nowhere'))->toBeNull();
});

it('caches successful address lookups but rejects invalid coordinates', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::sequence()
        ->push([['lat' => '29.7', 'lon' => '-95.3']])
        ->push([['lat' => '999', 'lon' => '-95.3']])]);

    $geocoder = new Geocoder(true);
    expect($geocoder->geocode('123 Unique Test Road'))->toBe(['latitude' => 29.7, 'longitude' => -95.3])
        ->and($geocoder->geocode('123 Unique Test Road'))->toBe(['latitude' => 29.7, 'longitude' => -95.3])
        ->and($geocoder->geocode('Invalid Coordinate Test Road'))->toBeNull();
    Http::assertSentCount(2);
});

it('rejects invalid manually submitted coordinates before saving', function () {
    Livewire::actingAs(User::factory()->create())->test('add-business-modal')
        ->set('name', 'Invalid Pin')
        ->set('category', 'Retail & Fashion')
        ->set('city', 'Atlanta')
        ->set('state', 'GA')
        ->set('address', '123 Main St')
        ->set('zip', '30303')
        ->set('description', 'A business.')
        ->set('latitude', 95)
        ->set('longitude', -84)
        ->call('save')
        ->assertHasErrors(['latitude']);
    $this->assertDatabaseMissing('businesses', ['name' => 'Invalid Pin']);
});

it('retries a street address without a misspelled city before using zip coordinates', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::sequence()
        ->push([])
        ->push([[
            'lat' => '29.9574563',
            'lon' => '-95.4430199',
            'address' => ['postcode' => '77067'],
        ]])
        ->push([['lat' => '29.9498112', 'lon' => '-95.4215264']])]);

    $coordinates = (new Geocoder(true))->geocodeListingAddress(
        '396 W Greens Rd',
        'Housotn',
        'TX',
        '77067',
    );

    expect($coordinates)->toBe(['latitude' => 29.9498112, 'longitude' => -95.4215264]);
});

it('stores coordinates when a listing is saved', function () {
    $this->mock(Geocoder::class)->shouldReceive('geocodeListingAddress')
        ->andReturn(['latitude' => 33.749, 'longitude' => -84.388]);

    Livewire::actingAs(User::factory()->create())->test('add-business-modal')
        ->set('name', 'Pinned Shop')
        ->set('category', 'Retail & Fashion')
        ->set('city', 'Atlanta')
        ->set('state', 'GA')
        ->set('address', '123 Main St')
        ->set('zip', '30303')
        ->set('description', 'x')
        ->call('save')
        ->assertHasNoErrors();

    $business = Business::where('name', 'Pinned Shop')->first();
    expect($business->latitude)->toBe(33.749)->and($business->longitude)->toBe(-84.388);
});

it('supports filtering and creating agriculture businesses', function () {
    Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Green Roots Farm',
        'category' => 'Agriculture',
        'location' => 'Macon, GA',
        'description' => 'Local produce and farm goods.',
        'is_verified' => true,
    ]);

    Livewire::test('business-list')
        ->call('selectCategory', 'Agriculture')
        ->assertSee('Green Roots Farm')
        ->assertDontSee('Atlanta Shop');

    Livewire::actingAs(User::factory()->create())->test('add-business-modal')
        ->assertSeeHtml('value="Agriculture"');
});

it('matches a zip code search to listings in that zip\'s city', function () {
    $this->mock(Geocoder::class)->shouldReceive('cityForZip')->with('30030')->andReturn('Decatur');
    Business::where('name', 'Decatur Shop')->update(['location' => 'Decatur, GA']);

    Livewire::test('business-list')
        ->set('location', '30030')
        ->set('distance', 'any')
        ->assertSee('Decatur Shop')
        ->assertDontSee('Macon Shop');
});

it('searches by state name or abbreviation without matching unrelated address text', function (string $search) {
    nearbyListing('Houston Store', 29.7604, -95.3698)
        ->update(['city' => 'Houston', 'state' => 'TX']);
    nearbyListing('Legacy Texas Store', 30.2672, -97.7431)
        ->update(['location' => 'Austin, TX']);
    nearbyListing('Wrong State Store', 33.7490, -84.3880)
        ->update(['city' => 'Atlanta', 'state' => 'GA', 'address' => '123 Texas Avenue']);

    Livewire::test('business-list')
        ->set('location', $search)
        ->assertSee('Houston Store')
        ->assertSee('Legacy Texas Store')
        ->assertDontSee('Wrong State Store')
        ->assertDontSee('Decatur Shop')
        ->call('showMap')
        ->assertSeeHtml('data-map-marker-count="2"');
})->with(['TX', ' tx ', 'Texas', 'tExAs']);

it('measures the distance filter from a typed zip code', function () {
    $geocoder = $this->mock(Geocoder::class);
    $geocoder->shouldReceive('coordinatesForZip')->with('77550')
        ->andReturn(['latitude' => 29.3013, 'longitude' => -94.7977]);
    $geocoder->shouldReceive('cityForZip')->andReturn('Galveston');
    nearbyListing('Houston Shop', 29.7604, -95.3698);

    Livewire::test('business-list')
        ->set('location', '77550')
        ->set('distance', '100')
        ->assertSee('Houston Shop')
        ->assertDontSee('Decatur Shop')
        ->assertDontSee('Chicago Shop')
        ->assertSeeHtml('data-distance-badge');
});
