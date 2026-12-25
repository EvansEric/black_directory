<?php

use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('counts unique signed-in users active within five minutes in user management', function () {
    config(['session.driver' => 'database', 'session.lifetime' => 30]);
    $this->freezeTime();
    $admin = User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create();
    $stale = User::factory()->create();
    $inactive = User::factory()->create(['is_active' => false]);
    $future = User::factory()->create();

    foreach ([
        ['admin-session', $admin->id, now()->timestamp],
        ['user-session', $user->id, now()->subMinutes(5)->timestamp],
        ['duplicate-session', $user->id, now()->subMinute()->timestamp],
        ['stale-session', $stale->id, now()->subMinutes(5)->subSecond()->timestamp],
        ['inactive-session', $inactive->id, now()->timestamp],
        ['guest-session', null, now()->timestamp],
        ['future-session', $future->id, now()->addMinute()->timestamp],
    ] as [$id, $userId, $lastActivity]) {
        DB::connection(config('session.connection'))->table(config('session.table'))->insert([
            'id' => $id,
            'user_id' => $userId,
            'payload' => base64_encode(serialize([])),
            'last_activity' => $lastActivity,
        ]);
    }

    Livewire::actingAs($admin)->test('pages::admin-dashboard')
        ->call('setSection', 'user-management')
        ->assertSee('Logged-in users active in the last 5 minutes')
        ->assertSeeHtml('data-active-users-count>2</p>');
});

it('shows an explicit unavailable message for non-database sessions', function () {
    config(['session.driver' => 'array']);
    $admin = User::factory()->create(['is_admin' => true]);

    Livewire::actingAs($admin)->test('pages::admin-dashboard')
        ->call('setSection', 'user-management')
        ->assertSee('Active user counts require database-backed sessions')
        ->assertDontSeeHtml('data-active-users-count');
});

it('loads the admin dashboard for admins', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Admin Dashboard')
        ->assertSee('wire:navigate href="'.route('admin.business-claims.index').'"', false);
});

it('denies access to non-admins', function () {
    $user = User::factory()->create(['is_admin' => false]);
    $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
});

it('denies access to guests', function () {
    $this->get(route('admin.dashboard'))->assertForbidden();
});

it('shows listing funnel counts and current-state shares', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $owner = User::factory()->create();

    foreach ([[false, false], [false, false], [true, false], [true, false], [true, true], [true, true], [true, true]] as $index => [$claimed, $verified]) {
        Business::create([
            'user_id' => $owner->id,
            'name' => "Listing {$index}",
            'category' => 'Retail & Fashion',
            'location' => 'Atlanta, GA',
            'description' => 'A business listing.',
            'is_claimed' => $claimed,
            'is_verified' => $verified,
        ]);
    }

    $this->actingAs($admin)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSeeHtml('data-listing-funnel="unclaimed">2</dd>')
        ->assertSeeHtml('data-listing-funnel="claimed">5</dd>')
        ->assertSeeHtml('data-listing-funnel="pending">2</dd>')
        ->assertSeeHtml('data-listing-funnel="verified">3</dd>')
        ->assertSeeHtml('data-listing-funnel="claimed-share">71.4%</span>')
        ->assertSeeHtml('data-listing-funnel="verified-share">60.0%</span>');
});

it('shows unavailable shares when listing funnel denominators are zero', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSeeHtml('data-listing-funnel="claimed-share">N/A</span>')
        ->assertSeeHtml('data-listing-funnel="verified-share">N/A</span>');

    Business::create([
        'user_id' => $admin->id,
        'name' => 'Unclaimed Listing',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A business listing.',
        'is_claimed' => false,
    ]);

    $this->get(route('admin.dashboard'))
        ->assertSeeHtml('data-listing-funnel="claimed-share">0.0%</span>')
        ->assertSeeHtml('data-listing-funnel="verified-share">N/A</span>');
});

it('rechecks administrator access on subsequent Livewire requests', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $dashboard = Livewire::actingAs($admin)->test('pages::admin-dashboard');

    $admin->update(['is_admin' => false]);

    $dashboard->call('setTimeFilter', 'week')->assertForbidden();
});

it('prevents ordinary admins from changing super-admin accounts or creating admins', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $superAdmin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true]);

    Livewire::actingAs($admin)->test('pages::admin-dashboard')
        ->call('toggleUserStatus', $superAdmin->id)
        ->assertForbidden();

    Livewire::actingAs($admin)->test('pages::admin-dashboard')
        ->call('deleteUser', $superAdmin->id)
        ->assertForbidden();

    $normalUser = User::factory()->create();
    Livewire::actingAs($admin)->test('pages::admin-dashboard')
        ->call('makeAdmin', $normalUser->id)
        ->assertForbidden();

    Livewire::actingAs($admin)->test('pages::admin-dashboard')
        ->set('editingUserId', $normalUser->id)
        ->set('editingUserIsAdmin', true)
        ->call('saveEditUser')
        ->assertForbidden();

    Livewire::actingAs($admin)->test('pages::admin-dashboard')
        ->set('editingUserId', $superAdmin->id)
        ->set('editingUserPassword', 'new-password')
        ->set('editingUserPasswordConfirm', 'new-password')
        ->call('saveEditUser')
        ->assertForbidden();

    Livewire::actingAs($admin)->test('pages::admin-dashboard')
        ->set('newUserName', 'New Admin')
        ->set('newUserEmail', 'new-admin@example.com')
        ->set('newUserPassword', 'password123')
        ->set('newUserPasswordConfirm', 'password123')
        ->set('newUserIsAdmin', true)
        ->call('saveAddUser')
        ->assertForbidden();

    expect($superAdmin->fresh()->is_active)->toBeTrue()
        ->and($superAdmin->fresh()->password)->toBe($superAdmin->password)
        ->and(User::where('email', 'new-admin@example.com')->exists())->toBeFalse();
});

it('invalidates existing sessions when an admin changes a user password', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create();
    $oldRememberToken = $user->remember_token;

    Livewire::actingAs($admin)->test('pages::admin-dashboard')
        ->set('editingUserId', $user->id)
        ->set('editingUserPassword', 'changed-password')
        ->set('editingUserPasswordConfirm', 'changed-password')
        ->call('saveEditUser')
        ->assertHasNoErrors();

    expect($user->fresh()->auth_session_version)->toBe(1)
        ->and($user->fresh()->remember_token)->not->toBe($oldRememberToken);
});

it('prevents removing or deactivating the last super admin', function () {
    $superAdmin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true]);

    Livewire::actingAs($superAdmin)->test('pages::admin-dashboard')
        ->call('toggleUserStatus', $superAdmin->id)
        ->assertForbidden();

    Livewire::actingAs($superAdmin)->test('pages::admin-dashboard')
        ->call('removeAdmin', $superAdmin->id)
        ->assertForbidden();

    expect($superAdmin->fresh()->is_admin)->toBeTrue()
        ->and($superAdmin->fresh()->is_super_admin)->toBeTrue()
        ->and($superAdmin->fresh()->is_active)->toBeTrue();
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
