<?php

use App\Models\Business;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function diningBusiness(string $tier = 'standard'): Business
{
    return Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Soul Kitchen',
        'category' => 'Dining & Food',
        'location' => 'Atlanta, GA',
        'address' => '123 Main St',
        'zip' => '30303',
        'description' => 'Comfort food made with care.',
        'is_verified' => true,
        'subscription_tier' => $tier,
        'subscription_status' => 'active',
        'subscription_ends_at' => $tier === 'free' ? null : now()->addMonth(),
    ]);
}

it('lets Standard dining businesses upload and remove food photos', function () {
    Storage::fake('public');
    $business = diningBusiness();

    $component = Livewire::actingAs($business->user)
        ->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->assertSeeHtml('data-food-photos-field')
        ->set('foodPhotos', [
            UploadedFile::fake()->image('meal.jpg'),
            UploadedFile::fake()->image('dessert.png'),
        ])
        ->call('save')
        ->assertHasNoErrors();

    $photos = $business->fresh()->food_photos;

    expect($photos)->toHaveCount(2);
    Storage::disk('public')->assertExists($photos);

    Livewire::actingAs($business->user)
        ->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->call('removeFoodPhoto', 0)
        ->call('save')
        ->assertHasNoErrors();

    expect($business->fresh()->food_photos)->toBe([$photos[1]]);
    Storage::disk('public')->assertMissing($photos[0]);
});

it('keeps the business image on listing cards and opens food photos from a lightbox', function () {
    Storage::fake('public');
    Storage::disk('public')->put('businesses/logo.webp', 'existing image');
    $business = diningBusiness();
    $business->update([
        'image' => 'businesses/logo.webp',
        'food_photos' => ['businesses/food/one.webp', 'businesses/food/two.webp'],
    ]);

    Livewire::test('business-list')
        ->assertSee('storage/businesses/logo.webp', false)
        ->assertSeeHtml('data-food-photo-lightbox-trigger')
        ->assertSeeHtml('data-food-photo-lightbox')
        ->assertSee('one.webp')
        ->assertSee('two.webp')
        ->assertSee('View 2 food photos');

    Livewire::test('business-details-modal')
        ->call('open', $business->id)
        ->assertSeeHtml('data-food-photo-gallery')
        ->assertSee('storage/businesses/food/one.webp', false)
        ->assertSee('storage/businesses/food/two.webp', false);
});

it('does not allow or show food photo galleries on free or non-dining listings', function () {
    $free = diningBusiness('free');
    $free->update(['food_photos' => ['businesses/food/hidden.webp']]);
    $retail = diningBusiness();
    $retail->update([
        'category' => 'Retail & Fashion',
        'food_photos' => ['businesses/food/hidden-retail.webp'],
    ]);

    Livewire::actingAs($free->user)
        ->test('add-business-modal')
        ->call('editBusiness', $free->id)
        ->assertDontSee('Upload up to 6 photos');

    expect($free->availableFoodPhotos())->toBe([])
        ->and($retail->availableFoodPhotos())->toBe([]);
});

it('limits a dining gallery to six total photos', function () {
    $business = diningBusiness();
    $business->update(['food_photos' => array_map(fn ($index) => "businesses/food/$index.webp", range(1, 5))]);

    Livewire::actingAs($business->user)
        ->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->set('foodPhotos', [
            UploadedFile::fake()->image('one.jpg'),
            UploadedFile::fake()->image('two.jpg'),
        ])
        ->call('save')
        ->assertHasErrors(['foodPhotos']);
});

it('rejects food photo paths that are not attached to the edited business', function () {
    $business = diningBusiness();
    $business->update(['food_photos' => ['businesses/food/owned.webp']]);

    Livewire::actingAs($business->user)
        ->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->set('existingFoodPhotos', ['businesses/food/another-business.webp'])
        ->call('save')
        ->assertForbidden();

    expect($business->fresh()->food_photos)->toBe(['businesses/food/owned.webp']);
});
