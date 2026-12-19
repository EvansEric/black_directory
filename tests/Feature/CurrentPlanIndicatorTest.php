<?php

use App\Models\Business;
use App\Models\User;
use App\Services\BusinessSubscriptionManager;
use App\Services\SubscriptionGating;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function standardListing(User $owner): Business
{
    return Business::create([
        'is_verified' => true,
        'user_id' => $owner->id, 'name' => 'Std Shop', 'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA', 'description' => 'x',
        'subscription_tier' => 'standard', 'billing_cycle' => 'monthly',
        'subscription_status' => 'active', 'subscription_ends_at' => now()->addMonth(),
    ]);
}

it('marks the owner’s current plan in the plan modal', function () {
    $owner = User::factory()->create();
    $business = standardListing($owner);

    Livewire::actingAs($owner)->test('subscription-modal')
        ->call('openSubscriptionModal', $business->id, 'standard')
        ->assertSeeHtml('data-current-plan-badge')
        ->assertSee('This is your current plan')
        ->call('selectTier', 'pro')
        ->assertDontSee('This is your current plan')
        ->call('selectTier', 'standard')
        ->call('selectCycle', 'annual')
        ->assertDontSee('This is your current plan');
});

it('does not start checkout for the plan the listing is already on', function () {
    $owner = User::factory()->create();
    $business = standardListing($owner);

    Livewire::actingAs($owner)->test('subscription-modal')
        ->call('openSubscriptionModal', $business->id, 'standard')
        ->call('checkout')
        ->assertNoRedirect();
});

it('keeps the plan options and checkout inside the dialog for every tier', function () {
    $component = Livewire::test('subscription-modal');

    foreach (['free', 'standard', 'pro'] as $tier) {
        $html = $component->call('selectTier', $tier)->html();
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);

        expect($xpath->query('//*[@data-plan-dialog]//*[@data-plan-options]')->length)->toBe(1)
            ->and($xpath->query('//*[@data-plan-dialog]//*[@data-plan-checkout]')->length)->toBe(1);
    }
});

it('marks the current plan on the pricing page', function () {
    $owner = User::factory()->create();
    standardListing($owner);

    Livewire::actingAs($owner)->test('pages::pricing')
        ->assertSee('Manage Standard (current)')
        ->assertSee('Choose Pro');
});

it('shows no current plan badge to guests on the pricing page', function () {
    Livewire::test('pages::pricing')->assertDontSeeHtml('data-current-plan-badge');
});

it('lists business images under Free rather than Standard', function () {
    $plans = Livewire::test('pages::pricing')->get('plans');
    $modal = html_entity_decode(Livewire::test('subscription-modal')->html());

    expect($plans[0]['features'])->toContain('Logo & Business Image')
        ->and($plans[1]['features'])->not->toContain('Logo & Business Image')
        ->and($plans[1]['features'])->toContain('Everything in Free Plan')
        ->and(substr_count($modal, '<span>Logo & Business Image</span>'))->toBe(1)
        ->and($modal)->toContain('<span>Everything in Free Plan</span>')
        ->and(SubscriptionGating::TIERS['free']['features'])->toContain('Logo & Business Image')
        ->and(SubscriptionGating::TIERS['standard']['features'])->toContain('Everything in Free Plan')
        ->and(SubscriptionGating::TIERS['standard']['features'])->not->toContain('Logo Upload');
});

it('shows the Featured badge benefit before all standard features on Pro', function () {
    $features = ['Priority Search Placement', 'Featured in Search Results with a Featured Badge', 'All Standard Features'];

    Livewire::test('pages::pricing')->assertSeeInOrder($features);
    Livewire::test('subscription-modal')->assertSeeInOrder($features);
});

it('keeps a paid plan that is waiting for a listing hidden and on Free', function () {
    $user = User::factory()->create();
    $user->forceFill([
        'pending_stripe_session_id' => 'cs_test_paid',
        'pending_plan_tier' => 'standard',
        'pending_billing_cycle' => 'monthly',
    ])->save();

    Livewire::actingAs($user)->test('navigation')
        ->assertSee('Free')
        ->assertDontSeeHtml('data-plan-pending')
        ->assertSee('Pending verification');

    Livewire::actingAs($user)->test('pages::pricing')->assertRedirect('/');
    Livewire::actingAs($user)->test('subscription-modal')
        ->call('openSubscriptionModal', null, 'standard')
        ->assertDispatched('show-subscription-modal')
        ->assertSet('selectedTier', 'free')
        ->assertSee('Choose Your Listing Plan');
});

it('shows the time left on a paid plan before downgrading to free', function () {
    $owner = User::factory()->create();
    $business = standardListing($owner);

    Livewire::actingAs($owner)->test('subscription-modal')
        ->call('openSubscriptionModal', $business->id)
        ->assertDontSeeHtml('data-downgrade-notice')
        ->call('selectTier', 'free')
        ->assertSeeHtml('data-downgrade-notice')
        ->assertSee('Your Standard plan stays active for')
        ->call('selectTier', 'standard')
        ->assertDontSeeHtml('data-downgrade-notice');
});

it('does not show a downgrade notice for businesses on the free plan', function () {
    $owner = User::factory()->create();
    $business = Business::create([
        'is_verified' => true,
        'user_id' => $owner->id, 'name' => 'Free Shop', 'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA', 'description' => 'x',
    ]);

    Livewire::actingAs($owner)->test('subscription-modal')
        ->call('openSubscriptionModal', $business->id)
        ->call('selectTier', 'free')
        ->assertDontSeeHtml('data-downgrade-notice');
});

it('redirects with the time left after downgrading to free', function () {
    $owner = User::factory()->create();
    $business = standardListing($owner);

    Livewire::actingAs($owner)->test('subscription-modal')
        ->call('openSubscriptionModal', $business->id)
        ->call('selectTier', 'free')
        ->call('checkout')
        ->assertRedirect('/');

    expect(session('status'))->toContain('Your Standard plan stays active for');
});

it('ignores a paid plan that is waiting for an unverified listing', function () {
    $user = User::factory()->create();
    $user->forceFill([
        'pending_stripe_session_id' => 'cs_test_paid',
        'pending_plan_tier' => 'standard',
        'pending_billing_cycle' => 'monthly',
    ])->save();

    $this->mock(BusinessSubscriptionManager::class)->shouldNotReceive('cancelPendingPlan');

    Livewire::actingAs($user)->test('subscription-modal')
        ->call('selectTier', 'free')
        ->assertDontSeeHtml('data-downgrade-notice')
        ->call('checkout');

    Livewire::actingAs($user->fresh())->test('navigation')
        ->assertSee('Free')
        ->assertDontSeeHtml('data-plan-pending');
});

it('falls back to Free once a downgraded pending plan has lapsed', function () {
    $user = User::factory()->create();
    $user->forceFill([
        'pending_stripe_session_id' => 'cs_test_paid',
        'pending_plan_tier' => 'standard',
        'pending_plan_ends_at' => now()->subDay(),
    ])->save();

    expect(SubscriptionGating::getOwnerTier($user))->toBe('free');
});

it('opens on the owner’s current plan from the Promote Your Listing button', function () {
    $owner = User::factory()->create();
    standardListing($owner);

    Livewire::actingAs($owner)->test('subscription-modal')
        ->call('openSubscriptionModal')
        ->assertSet('selectedTier', 'standard')
        ->assertSeeHtml('data-current-plan-badge')
        ->assertSee('This is your current plan');
});

it('refreshes the nav and plan modal when a listing changes plan', function () {
    $owner = User::factory()->create();
    $business = Business::create([
        'is_verified' => true,
        'user_id' => $owner->id, 'name' => 'Shop', 'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA', 'description' => 'x',
    ]);

    $nav = Livewire::actingAs($owner)->test('navigation')->assertSee('Free');
    $modal = Livewire::actingAs($owner)->test('subscription-modal')
        ->call('openSubscriptionModal', $business->id);

    $business->update(['subscription_tier' => 'pro', 'billing_cycle' => 'annual', 'subscription_status' => 'active']);

    $nav->dispatch('business-updated')->assertSee('Pro');
    $modal->dispatch('business-updated')
        ->assertSet('selectedTier', 'pro')
        ->assertSet('billingCycle', 'annual')
        ->assertSee('This is your current plan');
});

it('uses the checkout tier when two plans share one Stripe price', function () {
    config(['services.stripe.prices' => [
        'standard' => ['monthly' => 'price_shared', 'annual' => 'price_std_annual'],
        'pro' => ['monthly' => 'price_shared', 'annual' => 'price_pro_annual'],
    ]]);

    $owner = User::factory()->create();
    $business = standardListing($owner);
    $manager = app(BusinessSubscriptionManager::class);

    expect($manager->resolvePlan('price_shared'))->toBeNull()
        ->and($manager->resolvePlan('price_pro_annual'))->toBe(['pro', 'annual']);

    $manager->syncFromStripeSubscription($business, [
        'status' => 'active',
        'items' => ['data' => [['price' => ['id' => 'price_shared']]]],
        'metadata' => ['tier' => 'pro', 'billing_cycle' => 'monthly'],
        'current_period_end' => now()->addMonth()->timestamp,
    ]);

    expect($business->fresh()->subscription_tier)->toBe('pro');
});

it('only tags active pro listings as Featured in the directory', function () {
    $owner = User::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);
    $attributes = [
        'is_verified' => true, 'user_id' => $owner->id, 'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA', 'description' => 'x', 'featured' => true,
    ];

    $free = Business::create([...$attributes, 'name' => 'Free Shop', 'subscription_tier' => 'free']);
    $standard = Business::create([...$attributes, 'name' => 'Standard Shop', 'subscription_tier' => 'standard']);
    $adminFree = Business::create([...$attributes, 'user_id' => $admin->id, 'name' => 'Admin Shop', 'subscription_tier' => 'free']);
    $pro = Business::create([...$attributes, 'name' => 'Pro Shop', 'subscription_tier' => 'pro', 'featured' => false]);
    $expired = Business::create([
        ...$attributes, 'name' => 'Expired Shop', 'subscription_tier' => 'pro',
        'subscription_status' => 'canceled', 'subscription_ends_at' => now()->subDay(),
    ]);
    $grace = Business::create([
        ...$attributes, 'name' => 'Grace Shop', 'subscription_tier' => 'pro',
        'subscription_status' => 'canceled', 'subscription_ends_at' => now()->addDay(),
    ]);

    foreach ([$free, $standard, $adminFree, $expired] as $business) {
        expect($business->isFeatured())->toBeFalse();

        Livewire::test('business-list')->set('search', $business->name)
            ->assertSee($business->name)
            ->assertDontSeeHtml('data-featured-tag');
    }

    foreach ([$pro, $grace] as $business) {
        expect($business->isFeatured())->toBeTrue();

        Livewire::test('business-list')->set('search', $business->name)
            ->assertSee($business->name)
            ->assertSeeHtml('data-featured-tag');
    }
});
