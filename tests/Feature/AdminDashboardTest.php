<?php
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


