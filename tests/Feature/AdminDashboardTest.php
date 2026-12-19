<?php

use App\Models\Business;
use App\Models\User;
use Livewire\Livewire;

it('loads the admin dashboard for admins', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Admin Dashboard');
});

it('denies access to non-admins', function () {
    $user = User::factory()->create(['is_admin' => false]);
    $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
});

it('denies access to guests', function () {
    $this->get(route('admin.dashboard'))->assertForbidden();
});

it('groups user trends by weekday and month', function () {
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(12, 0));
    $admin = User::factory()->create(['is_admin' => true, 'created_at' => '2025-01-01 10:00:00']);
    User::factory()->create(['created_at' => '2026-03-10 10:00:00']);
    User::factory()->create(['created_at' => '2026-09-10 10:00:00']);
    User::factory()->create(['created_at' => '2026-12-14 10:00:00']);
    User::factory()->create(['created_at' => '2026-12-16 10:00:00']);

    $dashboard = Livewire::actingAs($admin)->test('pages::admin-dashboard');

    $dashboard->call('setTimeFilter', 'week');
    expect($dashboard->instance()->getNewUsersTrend())->toBe(['Monday' => 1, 'Wednesday' => 1]);

    $dashboard->call('setTimeFilter', 'year');
    expect($dashboard->instance()->getNewUsersTrend())->toBe(['March' => 1, 'September' => 1, 'December' => 2]);
});

it('invalidates old sessions when an account is deactivated, even after reactivation', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create();
    $business = Business::create([
        'user_id' => $user->id,
        'name' => 'Active Listing',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A paid listing.',
        'is_verified' => true,
        'subscription_tier' => 'standard',
        'subscription_status' => 'active',
    ]);
    $previousToken = $user->remember_token;

    Livewire::actingAs($admin)->test('pages::admin-dashboard')
        ->call('toggleUserStatus', $user->id);

    expect($user->fresh()->is_active)->toBeFalse()
        ->and($user->fresh()->auth_session_version)->toBe(1)
        ->and($user->fresh()->remember_token)->not->toBe($previousToken)
        ->and($business->fresh()->is_verified)->toBeTrue()
        ->and($business->fresh()->subscription_tier)->toBe('standard')
        ->and($business->fresh()->subscription_status)->toBe('active');

    Livewire::actingAs($admin)->test('pages::admin-dashboard')
        ->call('toggleUserStatus', $user->id);

    $this->actingAs($user->fresh())
        ->withSession(['auth.session_version' => 0])
        ->get(route('settings'))
        ->assertRedirect(route('home'));

    $this->assertGuest();

    Livewire::test('auth-modal')
        ->set('loginEmail', $user->email)
        ->set('loginPassword', 'password')
        ->call('login')
        ->assertHasNoErrors();

    $this->get(route('settings'))->assertOk();
});

it('blocks password sign-in for an inactive account', function () {
    $user = User::factory()->create(['is_active' => false]);

    Livewire::test('auth-modal')
        ->set('loginEmail', $user->email)
        ->set('loginPassword', 'password')
        ->call('login')
        ->assertHasErrors(['loginEmail']);

    $this->assertGuest();
});

it('keeps the admin menu available on business claim requests', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->get(route('admin.business-claims.index'))
        ->assertOk()
        ->assertSee('Business claim requests')
        ->assertSeeHtml('data-admin-menu')
        ->assertSeeHtml('aria-label="Admin menu"')
        ->assertSeeHtml('aria-current="page"')
        ->assertSee(route('admin.dashboard', ['section' => 'analytics']))
        ->assertSee(route('admin.dashboard', ['section' => 'businesses']))
        ->assertSee(route('admin.review-verifications.index'))
        ->assertSee(route('admin.dashboard', ['section' => 'user-management']));
});
