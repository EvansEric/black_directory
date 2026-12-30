<?php

use App\Models\Business;
use App\Models\User;
use App\Services\Geocoder;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Psr\Http\Message\RequestInterface;

function businessFor(User $user, array $attributes = []): Business
{
    return Business::create([
        'is_verified' => true,
        'user_id' => $user->id,
        'name' => 'Original Business',
        'category' => 'Dining & Food',
        'location' => 'Atlanta, GA',
        'address' => '123 Main Street',
        'zip' => '30303',
        'phone' => '(404)555-0100',
        'website' => 'https://example.com',
        'image' => 'businesses/original.webp',
        'description' => 'The original description.',
        'rating' => 4.5,
        'reviews_count' => 12,
        'featured' => false,
        'tags' => ['Local'],
        ...$attributes,
    ]);
}

it('allows free listings to upload, display, and replace a business image', function () {
    Storage::fake('public');
    $owner = User::factory()->create();

    Livewire::actingAs($owner)->test('add-business-modal')
        ->assertSeeHtml('wire:model="image"')
        ->set('name', 'Free Image Shop')
        ->set('city', 'Atlanta')
        ->set('state', 'GA')
        ->set('address', '123 Main St')
        ->set('zip', '30303')
        ->set('description', 'A local shop.')
        ->set('image', UploadedFile::fake()->image('first.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    $business = $owner->businesses()->firstOrFail();
    $firstImage = $business->image;
    expect($business->subscription_tier)->toBe('free')
        ->and($firstImage)->not->toBeNull();
    Storage::disk('public')->assertExists($firstImage);

    $business->update(['is_verified' => true]);
    Livewire::test('business-list')->assertSee('storage/'.$firstImage, false);

    Livewire::actingAs($owner)->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->assertSeeHtml('wire:model="image"')
        ->set('image', UploadedFile::fake()->image('replacement.png'))
        ->call('save')
        ->assertHasNoErrors();

    $replacement = $business->fresh()->image;
    expect($replacement)->not->toBe($firstImage);
    Storage::disk('public')->assertExists($replacement);
    Storage::disk('public')->assertMissing($firstImage);
    Livewire::test('business-list')->assertSee('storage/'.$replacement, false);
});

it('stores and displays business images using the configured image disk', function () {
    config(['filesystems.business_image_disk' => 'business-images']);
    Storage::fake('business-images', ['url' => 'https://images.example.test']);
    Storage::fake('public');
    $owner = User::factory()->create();

    Livewire::actingAs($owner)->test('add-business-modal')
        ->set('name', 'Bucket Image Shop')
        ->set('city', 'Atlanta')
        ->set('state', 'GA')
        ->set('address', '123 Main St')
        ->set('zip', '30303')
        ->set('description', 'A local shop.')
        ->set('image', UploadedFile::fake()->image('first.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    $business = $owner->businesses()->firstOrFail();
    $firstImage = $business->image;
    Storage::disk('business-images')->assertExists($firstImage);
    Storage::disk('public')->assertMissing($firstImage);

    $business->update(['is_verified' => true]);
    $url = 'https://images.example.test/'.$firstImage;
    Livewire::test('business-list')->assertSee($url, false);
    $this->get(route('businesses.show', $business))->assertSee($url, false);
    $this->actingAs($owner)->get(route('profile'))->assertSee($url, false);

    Livewire::actingAs($owner)->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->set('image', UploadedFile::fake()->image('replacement.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    $replacement = $business->fresh()->image;
    Storage::disk('business-images')->assertMissing($firstImage);
    Storage::disk('business-images')->assertExists($replacement);
    $business->fresh()->delete();
    Storage::disk('business-images')->assertMissing($replacement);
});

it('uses the public default for listings that reference its public image path', function () {
    config(['filesystems.business_image_disk' => 'business-images']);
    Storage::fake('business-images', ['url' => 'https://images.example.test']);
    $owner = User::factory()->create();
    $business = businessFor($owner, ['image' => Business::DEFAULT_IMAGE_PATH]);

    Livewire::test('business-list')
        ->assertSeeHtml('src="'.asset(Business::DEFAULT_IMAGE_PATH).'"')
        ->assertDontSee('https://images.example.test/'.Business::DEFAULT_IMAGE_PATH, false);
    $this->get(route('businesses.show', $business))
        ->assertSeeHtml('src="'.asset(Business::DEFAULT_IMAGE_PATH).'"');

    Storage::disk('business-images')->put(Business::DEFAULT_IMAGE_PATH, 'existing object');
    Livewire::actingAs($owner)->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->set('image', UploadedFile::fake()->image('replacement.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('business-images')->assertExists(Business::DEFAULT_IMAGE_PATH);
});

it('preserves an image still used by another listing when replacing or deleting it', function () {
    Storage::fake('public');
    $first = businessFor(User::factory()->create(), ['image' => 'businesses/shared.jpg']);
    $second = businessFor(User::factory()->create(), ['image' => 'businesses/shared.jpg']);
    Storage::disk('public')->put('businesses/shared.jpg', 'shared image');

    Livewire::actingAs($first->user)->test('add-business-modal')
        ->call('editBusiness', $first->id)
        ->set('image', UploadedFile::fake()->image('replacement.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertExists('businesses/shared.jpg');
    expect($second->fresh()->image)->toBe('businesses/shared.jpg');

    $third = businessFor(User::factory()->create(), ['image' => 'businesses/shared.jpg']);
    $second->delete();
    Storage::disk('public')->assertExists('businesses/shared.jpg');
    $third->delete();
    Storage::disk('public')->assertMissing('businesses/shared.jpg');
});

it('uploads business images to S3 without an object ACL', function () {
    $requests = [];
    config([
        'filesystems.business_image_disk' => 'business-images-s3',
        'filesystems.disks.business-images-s3' => [
            'driver' => 's3',
            'key' => 'test',
            'secret' => 'test',
            'region' => 'auto',
            'bucket' => 'test',
            'endpoint' => 'https://storage.example.test',
            'use_path_style_endpoint' => true,
            'http_handler' => function (RequestInterface $request) use (&$requests) {
                $requests[] = $request;

                return Create::promiseFor(new Response(200));
            },
        ],
    ]);

    Livewire::actingAs(User::factory()->create())->test('add-business-modal')
        ->set('name', 'S3 Image Shop')
        ->set('city', 'Atlanta')
        ->set('state', 'GA')
        ->set('address', '123 Main St')
        ->set('zip', '30303')
        ->set('description', 'A local shop.')
        ->set('image', UploadedFile::fake()->image('first.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    expect($requests)->toHaveCount(1)
        ->and($requests[0]->getMethod())->toBe('PUT')
        ->and($requests[0]->hasHeader('x-amz-acl'))->toBeFalse();
});

it('does not save a listing when storing its business image fails', function () {
    config(['filesystems.business_image_disk' => 'unavailable']);
    $component = Livewire::actingAs(User::factory()->create())->test('add-business-modal')
        ->set('name', 'Failed Image Shop')
        ->set('city', 'Atlanta')
        ->set('state', 'GA')
        ->set('address', '123 Main St')
        ->set('zip', '30303')
        ->set('description', 'A local shop.')
        ->set('image', UploadedFile::fake()->image('first.jpg'));

    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('put')->once()->andReturnFalse();
    Storage::set('unavailable', $disk);

    expect(fn () => $component->call('save'))->toThrow(RuntimeException::class, 'Unable to store the business image.');
    expect(Business::where('name', 'Failed Image Shop')->exists())->toBeFalse();
});

it('validates images uploaded to free listings', function () {
    $owner = User::factory()->create();
    $business = businessFor($owner);

    Livewire::actingAs($owner)->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->set('image', UploadedFile::fake()->createWithContent('invalid.txt', 'not an image'))
        ->call('save')
        ->assertHasErrors(['image']);

    expect($business->fresh()->image)->toBe('businesses/original.webp');
});

it('allows a business owner to edit their listing', function () {
    $owner = User::factory()->create();
    $business = businessFor($owner);

    $this->actingAs($owner);

    Livewire::test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->assertSet('editingBusinessId', $business->id)
        ->assertSet('name', 'Original Business')
        ->set('name', 'Updated Business')
        ->set('city', 'Decatur')
        ->set('state', 'GA')
        ->set('description', 'The updated description.')
        ->call('save')
        ->assertDispatched('business-updated')
        ->assertDispatched('business-saved');

    expect($business->fresh())
        ->name->toBe('Updated Business')
        ->location->toBe('Decatur, GA')
        ->description->toBe('The updated description.')
        ->image->toBe('businesses/original.webp')
        ->rating->toBe('4.5')
        ->reviews_count->toBe(12)
        ->featured->toBeFalse()
        ->tags->toBe(['Local'])
        ->is_verified->toBeTrue();
});

it('shows validation errors near the save button when editing a listing', function () {
    $owner = User::factory()->create();
    $business = businessFor($owner);

    Livewire::actingAs($owner)->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->set('category', 'Invalid category')
        ->call('save')
        ->assertHasErrors(['category'])
        ->assertSee('Please correct the following before saving:')
        ->assertSee('The selected category is invalid.');

    expect($business->fresh()->category)->toBe('Dining & Food');
});

it('allows insurance businesses to be listed and filtered by category', function () {
    $owner = User::factory()->create();

    Livewire::actingAs($owner)
        ->test('add-business-modal')
        ->assertSee('<option value="Insurance">Insurance</option>', false)
        ->set('name', 'Neighborhood Insurance')
        ->set('category', 'Insurance')
        ->set('city', 'Atlanta')
        ->set('state', 'GA')
        ->set('address', '123 Main St')
        ->set('zip', '30303')
        ->set('description', 'Insurance coverage for local families.')
        ->call('save')
        ->assertDispatched('business-saved');

    $business = Business::query()->where('name', 'Neighborhood Insurance')->firstOrFail();
    expect($business->category)->toBe('Insurance');

    Livewire::test('business-list')
        ->call('selectCategory', 'Insurance')
        ->assertDontSee('Neighborhood Insurance');

    $business->update(['is_verified' => true]);
    Livewire::test('business-list')
        ->assertSee('Insurance')
        ->call('selectCategory', 'Insurance')
        ->assertSee('Neighborhood Insurance')
        ->assertDontSee('Original Business');
});

it('applies an autocomplete address and saves its coordinates without geocoding', function () {
    $owner = User::factory()->create();
    $geocoder = $this->mock(Geocoder::class);
    $geocoder->shouldNotReceive('geocodeListingAddress');

    Livewire::actingAs($owner)
        ->test('add-business-modal')
        ->assertSee('data-address-autocomplete', false)
        ->set('name', 'Autocomplete Shop')
        ->set('category', 'Retail & Fashion')
        ->set('description', 'A nearby shop.')
        ->call('setAddressFromAutocomplete', '123 Peachtree St NE', 'Atlanta', 'GA', '30303', 33.755, -84.390)
        ->assertSet('address', '123 Peachtree St NE')
        ->assertSet('city', 'Atlanta')
        ->assertSet('state', 'GA')
        ->assertSet('zip', '30303')
        ->call('save')
        ->assertHasNoErrors();

    expect(Business::where('name', 'Autocomplete Shop')->firstOrFail())
        ->address->toBe('123 Peachtree St NE')
        ->latitude->toBe(33.755)
        ->longitude->toBe(-84.39);
});

it('saves a suite or apartment added after selecting an address', function () {
    $owner = User::factory()->create();
    $this->mock(Geocoder::class)->shouldNotReceive('geocodeListingAddress');

    Livewire::actingAs($owner)->test('add-business-modal')
        ->assertSee('Suite or Apartment (optional)')
        ->set('name', 'Suite Shop')
        ->set('description', 'A local shop.')
        ->call('setAddressFromAutocomplete', '123 Peachtree St NE', 'Atlanta', 'GA', '30303', 33.755, -84.390)
        ->set('addressUnit', 'Suite 200')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('addressUnit', '');

    $business = Business::where('name', 'Suite Shop')->firstOrFail();
    expect($business->address)->toBe('123 Peachtree St NE')
        ->and($business->address_unit)->toBe('Suite 200')
        ->and($business->latitude)->toBe(33.755)
        ->and($business->longitude)->toBe(-84.39);

    Livewire::actingAs($owner)->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->assertSet('addressUnit', 'Suite 200')
        ->set('addressUnit', 'Apt 3')
        ->call('save')
        ->assertHasNoErrors();

    expect($business->fresh()->address_unit)->toBe('Apt 3')
        ->and($business->fresh()->latitude)->toBe(33.755);
});

it('requires a street address when listing a business', function () {
    Livewire::actingAs(User::factory()->create())->test('add-business-modal')
        ->set('name', 'Suite Shop')
        ->set('city', 'Atlanta')
        ->set('state', 'GA')
        ->set('description', 'A local shop.')
        ->call('save')
        ->assertHasErrors(['address' => 'required']);
});

it('requires a street address when editing a business', function () {
    $owner = User::factory()->create();
    $business = businessFor($owner);

    Livewire::actingAs($owner)->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->set('address', '')
        ->call('save')
        ->assertHasErrors(['address' => 'required']);
});

it('requires a ZIP code when listing or editing a business', function () {
    Livewire::actingAs(User::factory()->create())->test('add-business-modal')
        ->set('name', 'ZIP Shop')
        ->set('city', 'Atlanta')
        ->set('state', 'GA')
        ->set('address', '123 Main St')
        ->set('description', 'A local shop.')
        ->call('save')
        ->assertHasErrors(['zip' => 'required']);

    $owner = User::factory()->create();
    $business = businessFor($owner);

    Livewire::actingAs($owner)->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->set('zip', '')
        ->call('save')
        ->assertHasErrors(['zip' => 'required']);
});

it('formats a phone number as (555)555-5555 before saving', function () {
    Livewire::actingAs(User::factory()->create())->test('add-business-modal')
        ->set('name', 'Phone Shop')
        ->set('city', 'Atlanta')
        ->set('state', 'GA')
        ->set('address', '123 Main St')
        ->set('zip', '30303')
        ->set('phone', '4045551212')
        ->set('description', 'A local shop.')
        ->call('save')
        ->assertHasNoErrors();

    expect(Business::where('name', 'Phone Shop')->firstOrFail()->phone)->toBe('(404)555-1212');
});

it('leaves existing combined addresses unchanged when editing', function () {
    $owner = User::factory()->create();
    $business = businessFor($owner, ['address' => '123 Main St, Suite 200']);

    Livewire::actingAs($owner)->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->assertSet('address', '123 Main St, Suite 200')
        ->assertSet('addressUnit', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($business->fresh()->address)->toBe('123 Main St, Suite 200')
        ->and($business->fresh()->address_unit)->toBeNull();
});

it('uses the existing address autocomplete flow while editing a listing', function () {
    $owner = User::factory()->create();
    $business = businessFor($owner);

    Livewire::actingAs($owner)
        ->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->call('setAddressFromAutocomplete', '456 Decatur St', 'Decatur', 'ga', '30030', 33.7748, -84.2963)
        ->assertSet('address', '456 Decatur St')
        ->assertSet('city', 'Decatur')
        ->assertSet('state', 'GA')
        ->call('save')
        ->assertHasNoErrors();

    expect($business->fresh())
        ->address->toBe('456 Decatur St')
        ->location->toBe('Decatur, GA')
        ->zip->toBe('30030');
});

it('exposes address autocomplete endpoints without exposing the Google key', function () {
    config()->set('services.google_maps.key', 'browser-key');

    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertSee(route('places.autocomplete'), false)
        ->assertDontSee('browser-key', false);
});

it('forbids a non-owner from opening the edit form', function () {
    $business = businessFor(User::factory()->create());

    $this->actingAs(User::factory()->create());

    Livewire::test('business-list')
        ->call('editBusiness', $business->id)
        ->assertForbidden();
});

it('paginates the business directory six listings at a time and resets on search', function () {
    $user = User::factory()->create();

    foreach (range(1, 8) as $index) {
        businessFor($user, ['name' => "Directory Business {$index}"]);
    }

    $component = Livewire::test('business-list');

    expect($component->instance()->businesses->count())->toBe(6);

    $component->call('nextPage');
    expect($component->instance()->businesses->count())->toBe(2);

    $component->set('search', 'Directory');
    expect($component->instance()->businesses->count())->toBe(6);
});

it('limits how many businesses an owner can add by tier', function () {
    $user = User::factory()->create();
    businessFor($user);

    Livewire::actingAs($user)
        ->test('add-business-modal')
        ->set('name', 'Second Business')
        ->set('city', 'Atlanta')
        ->set('state', 'GA')
        ->set('address', '123 Main St')
        ->set('zip', '30303')
        ->set('description', 'Another listing.')
        ->call('save')
        ->assertHasErrors('name');

    expect($user->businesses()->count())->toBe(1);

    businessFor($user, ['subscription_tier' => 'pro', 'subscription_status' => 'active']);

    Livewire::actingAs($user)
        ->test('add-business-modal')
        ->set('name', 'Third Business')
        ->set('city', 'Atlanta')
        ->set('state', 'GA')
        ->set('address', '123 Main St')
        ->set('zip', '30303')
        ->set('description', 'Another listing.')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->businesses()->count())->toBe(3);
});
