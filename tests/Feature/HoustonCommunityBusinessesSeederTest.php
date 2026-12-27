<?php

use App\Models\Business;
use App\Models\User;
use Database\Seeders\HoustonCommunityBusinessesSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;

it('adds ten nearby public unclaimed listings under the administrator', function () {
    $admin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true, 'is_active' => true]);

    $this->seed(HoustonCommunityBusinessesSeeder::class);

    $businesses = Business::query()->visibleTo(null)->nearby(29.7604, -95.3698, 25)->get();

    expect($businesses)->toHaveCount(10);
    foreach ($businesses as $business) {
        expect($business->user_id)->toBe($admin->id)
            ->and($business->is_claimed)->toBeFalse()
            ->and($business->is_verified)->toBeFalse();

        $this->get(route('businesses.show', $business))
            ->assertOk()
            ->assertSee('Claim this profile');
    }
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
        ->and($business->fresh()->description)->toBe('Updated by the owner.');
});

it('requires an active super administrator as the listing custodian', function () {
    $this->seed(HoustonCommunityBusinessesSeeder::class);
})->throws(ModelNotFoundException::class);
