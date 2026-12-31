<?php

use App\Models\Business;
use App\Models\User;
use App\Models\WorkflowNotification;
use App\Services\BusinessSubscriptionManager;
use App\Services\SubscriptionGating;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function postStripeWebhook($test, array $payload): void
{
    config(['cashier.webhook.secret' => 'whsec_test']);

    $body = json_encode($payload);
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$body}", 'whsec_test');

    $test->call('POST', '/api/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
    ], $body)->assertOk();
}

test('duplicate payment failure webhooks enqueue only one notification', function () {
    $user = User::factory()->create();
    $business = Business::create([
        'user_id' => $user->id,
        'name' => 'Billing Shop',
        'category' => 'Dining & Food',
        'location' => 'Houston, TX',
        'description' => 'A local business.',
        'stripe_id' => 'cus_failure_test',
        'subscription_status' => 'active',
    ]);
    $payload = ['type' => 'invoice.payment_failed', 'data' => ['object' => [
        'customer' => 'cus_failure_test', 'subscription' => 'sub_failure_test',
    ]]];
    postStripeWebhook($this, $payload);
    postStripeWebhook($this, $payload);

    expect($business->fresh()->subscription_status)->toBe('past_due')
        ->and(WorkflowNotification::query()->where('user_id', $user->id)->where('type', 'payment_failed')->count())->toBe(1);
});

test('models support camelCase subscription properties and snake_case attributes', function () {
    $user = User::factory()->create();

    $business = Business::create([
        'is_verified' => true,
        'user_id' => $user->id,
        'name' => 'Acme Supplies',
        'category' => 'Professional Services',
        'location' => 'Atlanta, GA',
        'description' => 'Great professional services.',
        'subscription_tier' => 'pro',
        'billing_cycle' => 'annual',
        'stripe_id' => 'cus_test123',
        'subscription_status' => 'active',
    ]);

    expect($business->subscriptionTier)->toBe('pro')
        ->and($business->billingCycle)->toBe('annual')
        ->and($business->stripe_id)->toBe('cus_test123')
        ->and($business->subscriptionStatus)->toBe('active');
});

test('feature gating correctly permits or gates features based on active tier', function () {
    $user = User::factory()->create();

    $freeBusiness = Business::create([
        'is_verified' => true,
        'user_id' => User::factory()->create()->id,
        'name' => 'Free Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Decatur, GA',
        'description' => 'Free tier business',
        'subscription_tier' => 'free',
        'subscription_status' => 'active',
    ]);

    $standardBusiness = Business::create([
        'is_verified' => true,
        'user_id' => $user->id,
        'name' => 'Standard Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Decatur, GA',
        'description' => 'Standard tier business',
        'subscription_tier' => 'standard',
        'subscription_status' => 'active',
    ]);

    $proBusiness = Business::create([
        'is_verified' => true,
        'user_id' => $user->id,
        'name' => 'Pro Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Decatur, GA',
        'description' => 'Pro tier business',
        'subscription_tier' => 'pro',
        'subscription_status' => 'active',
    ]);

    // Free Tier Gating Checks
    expect(canAccessLogo($freeBusiness))->toBeTrue();
    expect(canAccessCustomUrl($freeBusiness))->toBeFalse();

    // Standard Tier Gating Checks
    expect(canAccessLogo($standardBusiness))->toBeTrue();
    expect(canAccessCustomUrl($standardBusiness))->toBeTrue();
    expect(canAccessDescription($standardBusiness))->toBeTrue();

    // Pro Tier Gating Checks
    expect(canAccessLogo($proBusiness))->toBeTrue();
    expect(canAccessCustomUrl($proBusiness))->toBeTrue();
    expect(canAccessDescription($proBusiness))->toBeTrue();
});

test('subscription checkout and cancellation routes work', function () {
    $user = User::factory()->create();
    $business = Business::create([
        'is_verified' => true,
        'user_id' => $user->id,
        'name' => 'Test Business',
        'category' => 'Dining & Food',
        'location' => 'Atlanta, GA',
        'description' => 'Test desc',
        'subscription_tier' => 'free',
    ]);

    $this->actingAs($user);

    // Pricing endpoint
    $this->getJson('/subscriptions/pricing')
        ->assertOk()
        ->assertJsonPath('tiers.free.monthly_price', 0)
        ->assertJsonPath('tiers.free.features.3', 'Logo & Business Image')
        ->assertJsonPath('tiers.standard.monthly_price', 4.99)
        ->assertJsonPath('tiers.standard.annual_price', 47.90)
        ->assertJsonPath('tiers.pro.monthly_price', 9.99)
        ->assertJsonPath('tiers.pro.annual_price', 95.90)
        ->assertJsonMissingPath('tiers.spotlight');

    $this->get(route('pricing'))
        ->assertOk()
        ->assertSee('$4.99')
        ->assertSee('$47.90/year')
        ->assertSee('$9.99')
        ->assertSee('$95.90/year')
        ->assertSee('Save $11.98 per year')
        ->assertSee('Save $23.98 per year')
        ->assertSee('Example listing treatment')
        ->assertSee('Your final price is shown at checkout.');

    // Checkout must not grant access when Stripe is not configured.
    config(['services.stripe.prices.pro.monthly' => null]);

    $response = $this->postJson('/subscriptions/checkout', [
        'business_id' => $business->id,
        'tier' => 'pro',
        'billing_cycle' => 'monthly',
    ]);

    $response->assertStatus(503);
    expect($business->fresh()->subscription_tier)->toBe('free');

    $business->update([
        'subscription_tier' => 'pro',
        'subscription_status' => 'active',
        'billing_cycle' => 'annual',
    ]);

    $this->postJson('/subscriptions/checkout', [
        'business_id' => $business->id,
        'tier' => 'free',
        'billing_cycle' => 'monthly',
    ])
        ->assertOk()
        ->assertJsonPath('tier', 'free');

    expect($business->fresh()->subscription_tier)->toBe('free')
        ->and($business->fresh()->billing_cycle)->toBeNull()
        ->and($business->fresh()->subscription_status)->toBe('active');

    // Cancel request
    $cancelResponse = $this->postJson('/subscriptions/cancel', [
        'business_id' => $business->id,
    ]);

    $cancelResponse->assertOk();
    expect($business->fresh()->subscription_status)->toBe('canceled');
});

test('subscription cancellation requires the authenticated business owner', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $business = Business::create([
        'is_verified' => true,
        'user_id' => $owner->id,
        'name' => 'Owner-Only Subscription',
        'category' => 'Dining & Food',
        'location' => 'Atlanta, GA',
        'description' => 'Test desc',
        'subscription_tier' => 'pro',
        'subscription_status' => 'active',
    ]);

    $this->postJson('/subscriptions/cancel', ['business_id' => $business->id])
        ->assertForbidden();

    $this->actingAs($otherUser)
        ->postJson('/subscriptions/cancel', ['business_id' => $business->id])
        ->assertForbidden();

    expect($business->fresh()->subscription_status)->toBe('active');

    $this->actingAs($owner)
        ->postJson('/subscriptions/cancel', ['business_id' => $business->id])
        ->assertOk();

    expect($business->fresh()->subscription_status)->toBe('canceled');
});

test('stripe webhook handles subscription updates, deletions, and payment failures', function () {
    $user = User::factory()->create();
    $business = Business::create([
        'is_verified' => true,
        'user_id' => $user->id,
        'name' => 'Webhook Test Business',
        'category' => 'Dining & Food',
        'location' => 'Atlanta, GA',
        'description' => 'Test desc',
        'subscription_tier' => 'standard',
        'stripe_id' => 'cus_wh_123',
        'subscription_status' => 'active',
    ]);
    $business->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_wh_123',
        'stripe_status' => 'active',
        'stripe_price' => 'price_x',
        'quantity' => 1,
    ]);

    // 1. customer.subscription.updated
    postStripeWebhook($this, [
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => [
                'id' => 'sub_wh_123',
                'customer' => 'cus_wh_123',
                'status' => 'active',
                'items' => ['data' => [['id' => 'si_1', 'price' => ['id' => 'price_x', 'product' => 'prod_x'], 'quantity' => 1]]],
                'metadata' => [
                    'business_id' => $business->id,
                    'tier' => 'pro',
                    'billing_cycle' => 'annual',
                ],
            ],
        ],
    ]);

    expect($business->fresh()->subscription_tier)->toBe('pro')
        ->and($business->fresh()->billing_cycle)->toBe('annual');

    // 2. invoice.payment_failed
    postStripeWebhook($this, [
        'type' => 'invoice.payment_failed',
        'data' => [
            'object' => [
                'subscription' => 'sub_wh_123',
                'customer' => 'cus_wh_123',
            ],
        ],
    ]);

    expect($business->fresh()->subscription_status)->toBe('past_due');

    // 3. customer.subscription.deleted
    postStripeWebhook($this, [
        'type' => 'customer.subscription.deleted',
        'data' => [
            'object' => [
                'id' => 'sub_wh_123',
                'customer' => 'cus_wh_123',
            ],
        ],
    ]);

    expect($business->fresh()->subscription_status)->toBe('canceled')
        ->and($business->fresh()->subscription_tier)->toBe('free');
});

test('all Cashier webhook endpoints fail closed without a signing secret', function () {
    config(['cashier.webhook.secret' => null]);

    foreach (['/api/webhooks/stripe', '/stripe/webhook'] as $path) {
        $this->call('POST', $path, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], '{}')->assertStatus(503);
    }
});

test('listings search and directory queries order results by tier priority', function () {
    $user = User::factory()->create();

    $free = Business::create([
        'is_verified' => true,
        'user_id' => $user->id,
        'name' => 'A Free Business',
        'category' => 'Tech',
        'location' => 'Atlanta, GA',
        'description' => 'Free',
        'subscription_tier' => 'free',
        'subscription_status' => 'active',
        'rating' => 5.0,
    ]);

    $standard = Business::create([
        'is_verified' => true,
        'user_id' => $user->id,
        'name' => 'B Standard Business',
        'category' => 'Tech',
        'location' => 'Atlanta, GA',
        'description' => 'Standard',
        'subscription_tier' => 'standard',
        'subscription_status' => 'active',
        'rating' => 5.0,
    ]);

    $pro = Business::create([
        'is_verified' => true,
        'user_id' => $user->id,
        'name' => 'C Pro Business',
        'category' => 'Tech',
        'location' => 'Atlanta, GA',
        'description' => 'Pro',
        'subscription_tier' => 'pro',
        'subscription_status' => 'active',
        'rating' => 5.0,
    ]);

    $ordered = Business::query()->orderedByTier()->get();

    expect($ordered->pluck('id')->all())->toBe([
        $pro->id,
        $standard->id,
        $free->id,
    ]);

    $alphabetical = Business::query()->orderedByTier('name')->get();

    expect($alphabetical->pluck('id')->all())->toBe([
        $pro->id,
        $free->id,
        $standard->id,
    ]);
});

it('shows featured listings before flagged free and expired listings in every directory sort', function () {
    $owner = User::factory()->create();
    $attributes = [
        'user_id' => $owner->id, 'is_verified' => true, 'category' => 'Tech',
        'location' => 'Atlanta, GA', 'description' => 'Ordering test',
    ];

    foreach (range(1, 7) as $index) {
        Business::create([...$attributes, 'name' => "A Free $index", 'featured' => true]);
    }

    Business::create([
        ...$attributes, 'name' => 'B Expired', 'featured' => true, 'subscription_tier' => 'pro',
        'subscription_status' => 'canceled', 'subscription_ends_at' => now()->subDay(),
    ]);
    $pro = Business::create([
        ...$attributes, 'name' => 'Z Pro', 'featured' => false, 'subscription_tier' => 'pro',
    ]);

    foreach (['featured', 'name', 'rating'] as $sort) {
        Livewire::test('business-list')
            ->set('search', 'Ordering test')
            ->set('sortVal', $sort)
            ->assertSee($pro->name)
            ->assertSeeInOrder([$pro->name, 'A Free']);
    }
});

it('keeps priority search placement through a canceled subscription period', function () {
    $owner = User::factory()->create();
    $free = Business::create([
        'is_verified' => true,
        'user_id' => $owner->id,
        'name' => 'A Free Bakery',
        'category' => 'Dining & Food',
        'location' => 'Atlanta, GA',
        'description' => 'Bakery',
        'subscription_tier' => 'free',
        'subscription_status' => 'active',
    ]);
    $pro = Business::create([
        'is_verified' => true,
        'user_id' => $owner->id,
        'name' => 'Z Pro Bakery',
        'category' => 'Dining & Food',
        'location' => 'Atlanta, GA',
        'description' => 'Bakery',
        'subscription_tier' => 'pro',
        'subscription_status' => 'canceled',
        'subscription_ends_at' => now()->addWeek(),
    ]);
    $pro->forceFill(['created_at' => now()->subDay()])->save();

    Livewire::test('business-list')
        ->set('search', 'Bakery')
        ->assertSeeInOrder(['Z Pro Bakery', 'A Free Bakery']);

    $pro->update(['subscription_ends_at' => now()->subDay()]);

    Livewire::test('business-list')
        ->set('search', 'Bakery')
        ->assertSeeInOrder(['A Free Bakery', 'Z Pro Bakery']);

    expect($free->fresh()->canAccessPrioritySearch())->toBeFalse()
        ->and($pro->fresh()->canAccessPrioritySearch())->toBeFalse();
});

it('syncs the plan from a Stripe subscription object', function () {
    config(['services.stripe.prices.standard.monthly' => 'price_test_standard']);

    $owner = User::factory()->create();
    $business = Business::create([
        'is_verified' => true,
        'user_id' => $owner->id,
        'name' => 'Sync Co',
        'category' => 'Retail',
        'location' => 'Atlanta, GA',
        'description' => 'Test listing.',
    ]);

    app(BusinessSubscriptionManager::class)->syncFromStripeSubscription($business, [
        'status' => 'active',
        'items' => ['data' => [['price' => ['id' => 'price_test_standard'], 'current_period_end' => now()->addMonth()->timestamp]]],
    ]);

    expect($business->fresh()->subscription_tier)->toBe('standard')
        ->and($business->fresh()->billing_cycle)->toBe('monthly')
        ->and(SubscriptionGating::getOwnerTier($owner))->toBe('standard');
});

it('only lets the listing owner use the checkout success page', function () {
    $business = Business::create([
        'is_verified' => true,
        'user_id' => User::factory()->create()->id,
        'name' => 'Owned Co',
        'category' => 'Retail',
        'location' => 'Atlanta, GA',
        'description' => 'Test listing.',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('subscriptions.success', $business).'?session_id=cs_test')
        ->assertForbidden();
});

it('shows time left on a paid plan and keeps it until a downgrade takes effect', function () {
    $owner = User::factory()->create();
    $business = Business::create([
        'is_verified' => true,
        'user_id' => $owner->id,
        'name' => 'Paid Co',
        'category' => 'Retail',
        'location' => 'Atlanta, GA',
        'description' => 'Test listing.',
        'subscription_tier' => 'standard',
        'subscription_status' => 'active',
        'subscription_ends_at' => now()->addDays(20),
    ]);

    $this->actingAs($owner)->get(route('home'))
        ->assertSee('Standard')
        ->assertSee('data-plan-time-left', false)
        ->assertSee('Renews');

    // Downgrade requested: status canceled, but access continues until the period ends.
    $business->update(['subscription_status' => 'canceled']);

    expect(SubscriptionGating::getOwnerTier($owner))->toBe('standard');

    $this->actingAs($owner)->get(route('home'))
        ->assertSee('Standard')
        ->assertSee('then Free');

    // Once the paid period is over the plan falls back to Free.
    $business->update(['subscription_ends_at' => now()->subDay()]);

    expect(SubscriptionGating::getOwnerTier($owner))->toBe('free');
});
