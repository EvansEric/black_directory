<?php

use App\Models\Business;
use App\Models\BusinessClaim;
use App\Models\User;
use Database\Seeders\BusinessSeeder;
use Database\Seeders\HoustonCommunityBusinessesSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

it('publishes seeded listings without marking them verified', function () {
    $admin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true, 'is_active' => true]);

    $this->seed(HoustonCommunityBusinessesSeeder::class);

    $businesses = Business::query()->nearby(29.7604, -95.3698, 25)->get();

    expect($businesses)->toHaveCount(10)
        ->and(Business::query()->publiclyVisible()->count())->toBe(10);
    foreach ($businesses as $business) {
        expect($business->user_id)->toBe($admin->id)
            ->and($business->is_claimed)->toBeFalse()
            ->and($business->is_verified)->toBeFalse()
            ->and($business->is_seeded)->toBeTrue();

        $this->get(route('businesses.show', $business))
            ->assertOk()->assertSee('Claim this profile')
            ->assertSee('<link rel="canonical" href="'.route('businesses.show', $business).'">', false);
    }

    $business = $businesses->first();
    Livewire::test('business-list')->assertSee($business->name)
        ->assertSeeHtml('data-share-url="'.route('businesses.show', $business).'"');
    Livewire::test('business-details-modal')->call('open', $business->id)->assertSee($business->name);
    $this->get(route('sitemap.businesses', 1))->assertOk()->assertSee(route('businesses.show', $business));
    $this->postJson(route('businesses.engagement', $business), ['metric' => 'call_clicks'])->assertUnprocessable();
});

it('publishes listings created by the general business seeder without changing verification', function () {
    $this->seed(BusinessSeeder::class);
    $business = Business::query()->firstOrFail();
    $business->update(['is_verified' => false]);

    expect(Business::query()->publiclyVisible()->count())->toBe(10)
        ->and($business->fresh()->is_seeded)->toBeTrue();
    Livewire::test('business-list')->set('search', $business->name)
        ->assertSee($business->name)
        ->assertSeeHtml('data-share-url="'.route('businesses.show', $business).'"');
    $this->get(route('businesses.show', $business))->assertOk();
});

it('marks matching existing unclaimed Houston listings when the seeder is rerun', function () {
    $admin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true, 'is_active' => true]);
    $business = Business::create([
        'user_id' => $admin->id,
        'name' => 'The Breakfast Klub',
        'category' => 'Dining & Food',
        'city' => 'Houston',
        'state' => 'TX',
        'location' => 'Houston, TX',
        'description' => 'Existing description.',
        'is_claimed' => false,
    ]);

    $this->get(route('businesses.show', $business))->assertNotFound();
    $this->seed(HoustonCommunityBusinessesSeeder::class);

    expect($business->fresh()->is_seeded)->toBeTrue()
        ->and($business->fresh()->description)->toBe('Existing description.');
    $this->get(route('businesses.show', $business))->assertOk();
});

it('removes the seeded exception after a claim is approved', function () {
    $admin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true, 'is_active' => true]);
    $claimant = User::factory()->create();
    $this->seed(HoustonCommunityBusinessesSeeder::class);
    $business = Business::query()->where('name', 'The Breakfast Klub')->firstOrFail();

    $this->actingAs($claimant)->post(route('businesses.claim.store', $business), [
        'message' => 'I own and operate this local business.',
    ])->assertRedirect();
    $claim = BusinessClaim::query()->where('business_id', $business->id)->firstOrFail();
    $this->actingAs($admin)->patch(route('admin.business-claims.update', $claim), ['decision' => 'approve'])
        ->assertRedirect();

    expect($business->fresh()->is_verified)->toBeTrue()
        ->and($business->fresh()->is_seeded)->toBeFalse();
    $business->refresh()->update(['is_verified' => false]);
    $this->get(route('businesses.show', $business))->assertNotFound();
    Livewire::test('business-list')->assertDontSee($business->name);
});

it('does not duplicate or overwrite a listing when run again', function () {
    User::factory()->create(['is_admin' => true, 'is_super_admin' => true, 'is_active' => true]);
    $this->seed(HoustonCommunityBusinessesSeeder::class);

    $business = Business::query()->where('name', 'The Breakfast Klub')->firstOrFail();
    $owner = User::factory()->create();
    $business->update([
        'user_id' => $owner->id,
        'is_claimed' => true,
        'is_verified' => true,
        'description' => 'Updated by the owner.',
    ]);

    $this->seed(HoustonCommunityBusinessesSeeder::class);

    expect(Business::query()->count())->toBe(10)
        ->and($business->fresh()->user_id)->toBe($owner->id)
        ->and($business->fresh()->is_verified)->toBeTrue()
        ->and($business->fresh()->is_seeded)->toBeFalse()
        ->and($business->fresh()->description)->toBe('Updated by the owner.');
});

it('requires an active super administrator as the listing custodian', function () {
    $this->seed(HoustonCommunityBusinessesSeeder::class);
})->throws(ModelNotFoundException::class);
