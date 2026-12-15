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

it('allows super admins to remove complimentary tiers and revoke listing benefits', function () {
    $superAdmin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true]);
    $user = User::factory()->create();
    $business = Business::create([
        'user_id' => $user->id,
        'name' => 'Complimentary Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A local shop.',
        'is_verified' => true,
    ]);

    Livewire::actingAs($superAdmin)->test('pages::admin-dashboard')
        ->set('section', 'user-management')
        ->call('upgradeUserTier', $user->id, 'pro')
        ->assertSee('Remove Tier')
        ->call('removeUserTier', $user->id)
        ->assertDontSee('Remove Tier')
        ->assertHasNoErrors();

    expect($user->fresh()->complimentary_plan_tier)->toBeNull()
        ->and(SubscriptionGating::getOwnerTier($user->fresh()))->toBe('free')
        ->and(SubscriptionGating::businessLimit($user->fresh()))->toBe(1)
        ->and($business->fresh()->subscription_tier)->toBe('free')
        ->and($business->fresh()->canAccessVCard())->toBeFalse();
});

it('preserves paid listing data when granting and removing complimentary access', function (?string $billingCycle) {
    $superAdmin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true]);
    $user = User::factory()->create();
    $business = Business::create([
        'user_id' => $user->id,
        'name' => 'Paid Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A paying shop.',
        'is_verified' => true,
        'subscription_tier' => 'standard',
        'billing_cycle' => $billingCycle,
        'subscription_status' => 'active',
    ]);
    $subscription = $business->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_preserved',
        'stripe_status' => 'active',
        'stripe_price' => 'price_standard_monthly',
        'quantity' => 1,
    ]);
    $original = $business->fresh()->getAttributes();
    $originalSubscription = $subscription->fresh()->getAttributes();

    $component = Livewire::actingAs($superAdmin)->test('pages::admin-dashboard')
        ->call('upgradeUserTier', $user->id, 'pro')
        ->assertHasNoErrors();

    expect($business->fresh()->getAttributes())->toBe($original)
        ->and(SubscriptionGating::getOwnerTier($user->fresh()))->toBe('pro');

    $component->call('removeUserTier', $user->id)->assertHasNoErrors();

    expect($business->fresh()->getAttributes())->toBe($original)
        ->and($subscription->fresh()->getAttributes())->toBe($originalSubscription)
        ->and(SubscriptionGating::getOwnerTier($user->fresh()))->toBe('standard');
})->with(['monthly', null]);

it('prevents regular admins from removing complimentary tiers', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create(['complimentary_plan_tier' => 'pro']);

    Livewire::actingAs($admin)->test('pages::admin-dashboard')
        ->call('removeUserTier', $user->id)
        ->assertForbidden();

    expect($user->fresh()->complimentary_plan_tier)->toBe('pro');
});
