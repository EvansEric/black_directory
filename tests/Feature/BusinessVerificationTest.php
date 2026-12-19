<?php

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function pendingListing(User $owner): Business
{
    return Business::create([
        'user_id' => $owner->id, 'name' => 'Pending Shop', 'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA', 'description' => 'x',
    ]);
}

it('hides unverified listings from the public but shows them to the owner and admins', function () {
    $owner = User::factory()->create();
    pendingListing($owner);

    Livewire::test('business-list')->assertDontSee('Pending Shop');
    Livewire::actingAs(User::factory()->create())->test('business-list')->assertDontSee('Pending Shop');
    Livewire::actingAs($owner)->test('business-list')
        ->assertSee('Pending Shop')
        ->assertDontSee('title="Upgrade subscription"', false)
        ->assertDontSee('title="View listing plans"', false);
    Livewire::actingAs(User::factory()->create(['is_admin' => true]))->test('business-list')->assertSee('Pending Shop');
});

it('disables paid plans until the selected business is verified', function () {
    $owner = User::factory()->create();
    $business = pendingListing($owner);

    $modal = Livewire::actingAs($owner)->test('subscription-modal')
        ->call('openSubscriptionModal', $business->id, 'pro')
        ->assertDispatched('show-subscription-modal')
        ->assertSet('selectedTier', 'free')
        ->assertSee('Start with a Free business listing. Paid plans are available after your business is verified.')
        ->call('selectTier', 'standard')
        ->assertSet('selectedTier', 'free')
        ->assertHasErrors(['plan']);

    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML($modal->html());
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($document);

    expect($xpath->query('//button[@data-plan-tier="free" and not(@disabled)]')->length)->toBe(1)
        ->and($xpath->query('//button[@data-plan-tier="standard" and @disabled]')->length)->toBe(1)
        ->and($xpath->query('//button[@data-plan-tier="pro" and @disabled]')->length)->toBe(1);

    $business->update(['is_verified' => true]);
    $modal->dispatch('business-updated')
        ->call('selectTier', 'pro')
        ->assertSet('selectedTier', 'pro')
        ->assertDontSee('Start with a Free business listing. Paid plans are available after your business is verified.');

    $document->loadHTML($modal->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->query('//button[(@data-plan-tier="standard" or @data-plan-tier="pro") and not(@disabled)]')->length)->toBe(2);

    $business->update(['is_verified' => false]);
    $modal->call('checkout')->assertHasErrors(['plan'])->assertNoRedirect();
});

it('explains the paid plan requirement before account registration', function () {
    Livewire::test('auth-modal')
        ->assertSee('Start with a Free business listing. Paid plans are available after your business is verified.');
});

it('shows Free as an available choice for guests and users without a business', function () {
    Livewire::test('subscription-modal')
        ->call('openSubscriptionModal')
        ->assertSet('selectedTier', 'free')
        ->assertSeeHtml('data-plan-tier="standard"')
        ->call('selectTier', 'pro')
        ->assertSet('selectedTier', 'free')
        ->assertHasErrors(['plan']);

    Livewire::actingAs(User::factory()->create())->test('subscription-modal')
        ->call('openSubscriptionModal', null, 'standard')
        ->assertSet('selectedTier', 'free')
        ->assertSee('Choose Free Plan')
        ->call('checkout')
        ->assertDispatched('open-add-modal');
});

it('promotes a user to admin from the command line', function () {
    $user = User::factory()->create();

    $this->artisan('user:make-admin', ['email' => $user->email])->assertSuccessful();

    expect($user->fresh()->is_admin)->toBeTrue();
});

it('promotes a user to super admin with admin access from the command line', function () {
    $user = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);

    $this->artisan('app:make-super-admin', ['email' => $user->email])
        ->expectsOutput("{$user->email} is now a super admin.")
        ->assertSuccessful();

    expect($user->fresh()->is_admin)->toBeTrue()
        ->and($user->fresh()->is_super_admin)->toBeTrue();

    $this->actingAs($user->fresh())->get(route('admin.dashboard'))->assertOk();
});

it('fails without changing users when the super admin email is not found', function () {
    $user = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);

    $this->artisan('app:make-super-admin', ['email' => 'missing@example.com'])
        ->expectsOutput('No user found with that email.')
        ->assertFailed();

    expect($user->fresh()->is_admin)->toBeFalse()
        ->and($user->fresh()->is_super_admin)->toBeFalse();
});

it('hides subscription upgrades from admins viewing listings they own', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $superAdmin = User::factory()->create(['is_super_admin' => true]);

    foreach ([$admin, $superAdmin] as $owner) {
        Business::create([
            'is_verified' => true,
            'user_id' => $owner->id,
            'name' => $owner->is_admin ? 'Admin Shop' : 'Super Admin Shop',
            'category' => 'Retail & Fashion',
            'location' => 'Atlanta, GA',
            'description' => 'Verified listing.',
        ]);

        Livewire::actingAs($owner)->test('business-list')
            ->assertDontSee('title="Upgrade subscription"', false);
    }
});

it('verifies a business from the command line', function () {
    $business = pendingListing(User::factory()->create());

    $this->artisan('business:verify', ['id' => $business->id])->assertSuccessful();

    expect($business->fresh()->is_verified)->toBeTrue();
});
