<?php

use App\Models\Business;
use App\Models\User;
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
        ->assertStatus(409);
});
