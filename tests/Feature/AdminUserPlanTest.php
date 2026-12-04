<?php

use App\Models\Business;
use App\Models\User;
use App\Services\SubscriptionGating;
use Livewire\Livewire;

it('allows a super admin to upgrade a user and all verified listings', function () {
    $superAdmin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true]);
    $user = User::factory()->create();
    $verified = Business::create([
        'user_id' => $user->id,
        'name' => 'Verified Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A verified shop.',
        'is_verified' => true,
    ]);
    $pending = Business::create([
        'user_id' => $user->id,
        'name' => 'Pending Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A pending shop.',
    ]);

    Livewire::actingAs($superAdmin)
        ->test('pages::admin-dashboard')
        ->call('upgradeUserTier', $user->id, 'pro')
        ->assertHasNoErrors();

    expect($verified->fresh())
        ->subscription_tier->toBe('pro')
        ->subscription_status->toBe('active')
        ->and($pending->fresh()->subscription_tier)->toBe('free');
});

it('prevents regular admins from changing user tiers', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create();

    Livewire::actingAs($admin)
        ->test('pages::admin-dashboard')
        ->call('upgradeUserTier', $user->id, 'pro')
        ->assertForbidden();
});

it('requires a verified listing before granting a complimentary tier', function () {
    $superAdmin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true]);
    $user = User::factory()->create();

    Livewire::actingAs($superAdmin)
        ->test('pages::admin-dashboard')
        ->call('upgradeUserTier', $user->id, 'standard')
        ->assertHasNoErrors();

    expect($user->fresh())
        ->complimentary_plan_tier->toBe('standard')
        ->and(SubscriptionGating::getOwnerTier($user->fresh()))->toBe('standard');
});

it('applies a complimentary plan to future verified listings', function () {
    $superAdmin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true]);
    $user = User::factory()->create();

    Livewire::actingAs($superAdmin)
        ->test('pages::admin-dashboard')
        ->call('upgradeUserTier', $user->id, 'pro');

    $business = Business::create([
        'user_id' => $user->id,
        'name' => 'Future Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A future shop.',
    ]);

    expect(SubscriptionGating::businessLimit($user->fresh()))->toBe(5)
        ->and($business->fresh()->canAccessVCard())->toBeFalse();

    Livewire::actingAs($superAdmin)
        ->test('pages::admin-dashboard')
        ->call('verifyBusiness', $business->id);

    $business = $business->fresh();

    expect($business->subscription_tier)->toBe('pro')
        ->and($business->canAccessVCard())->toBeTrue();
});
