<?php

use App\Models\Business;
use App\Models\User;
use App\Services\BusinessSubscriptionManager;
use App\Services\PaidTrialService;
use App\Services\SubscriptionGating;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Collection as StripeCollection;
use Stripe\Customer;
use Stripe\Service\Checkout\CheckoutServiceFactory;
use Stripe\Service\CustomerService;
use Stripe\Service\SubscriptionService;
use Stripe\StripeClient;
use Stripe\Subscription as StripeSubscription;
use Symfony\Component\HttpKernel\Exception\HttpException;

function trialListing(User $user, array $attributes = []): Business
{
    return Business::create([
        'user_id' => $user->id,
        'name' => 'Trial Shop',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'description' => 'A verified listing.',
        'is_verified' => true,
        ...$attributes,
    ]);
}

it('starts a card-free trial and expires its features and directory placement after 30 days', function () {
    $this->travelTo(now()->startOfSecond());
    $user = User::factory()->create();
    $business = trialListing($user, ['perk_title' => 'Trial perk']);
    $free = trialListing(User::factory()->create(), ['name' => 'A Free Shop']);

    Livewire::actingAs($user)->test('subscription-modal')
        ->call('openSubscriptionModal', $business->id, 'pro')
        ->assertSee('No card required')
        ->call('startTrial')
        ->assertRedirect(route('profile'));

    $business->refresh();
    expect($user->fresh()->paid_trial_started_at->equalTo(now()))->toBeTrue()
        ->and($business->subscription_ends_at->equalTo(now()->addDays(30)))->toBeTrue()
        ->and(SubscriptionGating::getEffectiveTier($business))->toBe('pro')
        ->and(Business::query()->withAvailablePerk()->whereKey($business->id)->exists())->toBeTrue()
        ->and(Business::query()->orderedByTier('name')->first()->id)->toBe($business->id);

    $this->actingAs($user)->get(route('profile'))->assertSee('Free trial ends');

    $this->travel(30)->days();
    expect(SubscriptionGating::getEffectiveTier($business->fresh()))->toBe('free')
        ->and(Business::query()->withAvailablePerk()->whereKey($business->id)->exists())->toBeFalse()
        ->and(Business::query()->orderedByTier('name')->first()->id)->toBe($free->id);
});

it('enforces one trial per account even after cancellation and listing deletion', function () {
    $user = User::factory()->create();
    $business = trialListing($user);
    $trials = app(PaidTrialService::class);
    $trials->start($user, $business, 'standard');

    app(BusinessSubscriptionManager::class)->selectFreePlan($business->fresh());
    $business->delete();
    $next = trialListing($user, ['name' => 'Replacement']);

    expect(fn () => $trials->start($user, $next, 'pro'))
        ->toThrow(HttpException::class, 'not eligible');
});

it('rejects unauthorized, unverified, already paid, and pending-checkout trials', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $business = trialListing($owner);
    $trials = app(PaidTrialService::class);

    expect(fn () => $trials->start($other, $business, 'pro'))->toThrow(HttpException::class, 'Unauthorized');
    $business->update(['is_verified' => false]);
    expect(fn () => $trials->start($owner, $business, 'pro'))->toThrow(HttpException::class, 'not eligible');
    $business->update(['is_verified' => true, 'subscription_tier' => 'standard']);
    expect(fn () => $trials->start($owner, $business, 'pro'))->toThrow(HttpException::class, 'not eligible');
    $business->update(['subscription_tier' => 'free']);
    $owner->forceFill(['checkout_token' => (string) Str::uuid(), 'checkout_expires_at' => now()->addHour()])->save();
    expect(fn () => $trials->start($owner, $business, 'pro'))->toThrow(HttpException::class, 'not eligible');
});

it('preserves the trial end when starting a paid checkout', function (int $daysLeft, string $expectedField) {
    $this->travelTo(now()->startOfSecond());
    config(['cashier.secret' => 'sk_test_configured', 'services.stripe.prices.pro.monthly' => 'price_pro']);
    $owner = User::factory()->create();
    $business = trialListing($owner, ['stripe_id' => 'cus_trial']);
    app(PaidTrialService::class)->start($owner, $business, 'pro');
    $trialEnd = $business->fresh()->subscription_ends_at;
    $this->travelTo($trialEnd->copy()->subDays($daysLeft));

    $customers = Mockery::mock(CustomerService::class);
    $customers->shouldReceive('retrieve')->once()->andReturn(Customer::constructFrom(['id' => 'cus_trial']));
    $stripe = Mockery::mock(StripeClient::class);
    $stripe->shouldReceive('request')->once()->withArgs(function (string $method, string $path, array $payload) use ($trialEnd, $expectedField): bool {
        expect($method)->toBe('post')->and($path)->toBe('/v1/checkout/sessions');
        expect($payload['payment_method_collection'])->toBe('always')
            ->and($payload['subscription_data'][$expectedField])->toBe($trialEnd->timestamp);

        if ($expectedField === 'billing_cycle_anchor') {
            expect($payload['subscription_data']['proration_behavior'])->toBe('none');
        }

        return true;
    })->andReturn(StripeSession::constructFrom(['id' => 'cs_trial', 'url' => 'https://checkout.stripe.test/session']));
    $checkout = new CheckoutServiceFactory($stripe);
    $stripe->shouldReceive('getService')->with('customers')->andReturn($customers);
    $stripe->shouldReceive('getService')->with('checkout')->andReturn($checkout);
    app()->bind(StripeClient::class, fn () => $stripe);

    $manager = app(BusinessSubscriptionManager::class);
    $first = $manager->createCheckout($business->fresh(), 'pro', 'monthly');
    $second = $manager->createCheckout($business->fresh(), 'pro', 'monthly');

    expect($first)->toBe($second)
        ->and($first['id'])->toBe('cs_trial')
        ->and(DB::table('users')->where('id', $owner->id)->value('checkout_session_url'))->not->toBe($first['url'])
        ->and(fn () => $manager->createCheckout($business->fresh(), 'standard', 'monthly'))
        ->toThrow(HttpException::class, 'already in progress');
})->with([[20, 'trial_end'], [1, 'billing_cycle_anchor']]);

it('blocks an unresolved checkout until it can be safely reconciled', function () {
    $user = User::factory()->create();
    $business = trialListing($user);
    $user->forceFill([
        'checkout_token' => (string) Str::uuid(),
        'checkout_expires_at' => now()->addMinute(),
        'checkout_business_id' => $business->id,
    ])->save();

    expect(app(PaidTrialService::class)->isEligible($user, $business))->toBeFalse()
        ->and(fn () => app(BusinessSubscriptionManager::class)->cancelPendingCheckout($user))
        ->toThrow(HttpException::class, 'still being processed');

    $user->forceFill(['checkout_expires_at' => now()->subMinute()])->save();
    app(BusinessSubscriptionManager::class)->reconcileExpiredCheckout($user);

    expect($user->fresh()->checkout_token)->toBeNull()
        ->and(app(PaidTrialService::class)->isEligible($user->fresh(), $business))->toBeTrue();
});

it('expires an open Stripe checkout before releasing its reservation', function () {
    $user = User::factory()->create();
    $business = trialListing($user, ['stripe_id' => 'cus_pending']);
    $token = (string) Str::uuid();
    $user->forceFill([
        'checkout_token' => $token,
        'checkout_business_id' => $business->id,
        'checkout_session_id' => 'cs_pending',
        'checkout_expires_at' => now()->addMinutes(30),
    ])->save();
    $open = StripeSession::constructFrom([
        'id' => 'cs_pending', 'status' => 'open', 'customer' => 'cus_pending',
        'metadata' => ['checkout_token' => $token, 'business_id' => (string) $business->id],
    ]);
    $expired = StripeSession::constructFrom(['id' => 'cs_pending', 'status' => 'expired']);
    $stripe = Mockery::mock(StripeClient::class);
    $stripe->shouldReceive('getService')->with('checkout')->andReturn(new CheckoutServiceFactory($stripe));
    $stripe->shouldReceive('request')->once()->withArgs(fn (string $method, string $path): bool => $method === 'get' && $path === '/v1/checkout/sessions/cs_pending')->andReturn($open);
    $stripe->shouldReceive('request')->once()->withArgs(fn (string $method, string $path): bool => $method === 'post' && $path === '/v1/checkout/sessions/cs_pending/expire')->andReturn($expired);
    app()->bind(StripeClient::class, fn () => $stripe);

    app(BusinessSubscriptionManager::class)->cancelPendingCheckout($user);

    expect($user->fresh()->checkout_token)->toBeNull();
});

it('recovers an expired checkout when Stripe created it but its response was lost', function () {
    $user = User::factory()->create();
    $business = trialListing($user, ['stripe_id' => 'cus_recover']);
    $token = (string) Str::uuid();
    $user->forceFill([
        'checkout_token' => $token,
        'checkout_business_id' => $business->id,
        'checkout_expires_at' => now()->subMinute(),
    ])->save();
    $session = StripeSession::constructFrom([
        'id' => 'cs_recovered', 'status' => 'expired', 'customer' => 'cus_recover',
        'metadata' => ['checkout_token' => $token, 'business_id' => (string) $business->id],
    ]);
    $collection = StripeCollection::constructFrom(['object' => 'list', 'data' => [$session], 'has_more' => false, 'url' => '/v1/checkout/sessions']);
    $stripe = Mockery::mock(StripeClient::class);
    $stripe->shouldReceive('getService')->with('checkout')->andReturn(new CheckoutServiceFactory($stripe));
    $stripe->shouldReceive('requestCollection')->once()->andReturn($collection);
    $stripe->shouldReceive('request')->once()->andReturn($session);
    app()->bind(StripeClient::class, fn () => $stripe);

    app(BusinessSubscriptionManager::class)->reconcileExpiredCheckout($user);

    expect($user->fresh()->checkout_token)->toBeNull();
});

it('syncs a completed trial checkout without making the trial permanent', function () {
    $this->travelTo(now()->startOfSecond());
    $user = User::factory()->create();
    $business = trialListing($user, ['stripe_id' => 'cus_trial_sync']);
    app(PaidTrialService::class)->start($user, $business, 'pro');
    $endsAt = $business->fresh()->subscription_ends_at;
    $token = (string) Str::uuid();
    $user->forceFill([
        'checkout_token' => $token,
        'checkout_business_id' => $business->id,
        'checkout_session_id' => 'cs_sync',
        'checkout_expires_at' => now()->addMinutes(30),
    ])->save();
    $session = StripeSession::constructFrom([
        'id' => 'cs_sync',
        'mode' => 'subscription',
        'status' => 'complete',
        'payment_status' => 'no_payment_required',
        'customer' => 'cus_trial_sync',
        'metadata' => ['business_id' => (string) $business->id, 'tier' => 'pro', 'billing_cycle' => 'monthly', 'checkout_token' => $token],
        'subscription' => [
            'id' => 'sub_trial',
            'status' => 'trialing',
            'trial_end' => $endsAt->timestamp,
            'items' => ['data' => [['id' => 'si_trial', 'price' => ['id' => 'price_trial', 'product' => 'prod_trial'], 'quantity' => 1]]],
        ],
    ]);
    $stripe = Mockery::mock(StripeClient::class);
    $stripe->shouldReceive('getService')->with('checkout')->andReturn(new CheckoutServiceFactory($stripe));
    $stripe->shouldReceive('request')->once()->andReturn($session);
    app()->bind(StripeClient::class, fn () => $stripe);

    expect(app(BusinessSubscriptionManager::class)->syncFromCheckoutSession($business->fresh(), 'cs_sync'))->toBeTrue()
        ->and($user->fresh()->checkout_token)->toBeNull()
        ->and($business->fresh()->subscription_status)->toBe('trialing')
        ->and($business->fresh()->subscription_ends_at->equalTo($endsAt))->toBeTrue()
        ->and($business->subscription('default')->trial_ends_at->equalTo($endsAt))->toBeTrue();

    $this->travelTo($endsAt);
    expect(SubscriptionGating::getEffectiveTier($business->fresh()))->toBe('free');
});

it('does not activate an unpaid or incomplete checkout', function (string $paymentStatus, string $subscriptionStatus) {
    $user = User::factory()->create();
    $business = trialListing($user, ['stripe_id' => 'cus_unpaid']);
    $session = StripeSession::constructFrom([
        'id' => 'cs_unpaid',
        'mode' => 'subscription',
        'status' => 'complete',
        'payment_status' => $paymentStatus,
        'customer' => 'cus_unpaid',
        'metadata' => ['business_id' => (string) $business->id],
        'subscription' => ['id' => 'sub_unpaid', 'status' => $subscriptionStatus],
    ]);
    $stripe = Mockery::mock(StripeClient::class);
    $stripe->shouldReceive('getService')->with('checkout')->andReturn(new CheckoutServiceFactory($stripe));
    $stripe->shouldReceive('request')->once()->andReturn($session);
    app()->bind(StripeClient::class, fn () => $stripe);

    expect(app(BusinessSubscriptionManager::class)->syncFromCheckoutSession($business, 'cs_unpaid'))->toBeFalse()
        ->and($business->fresh()->subscription_tier)->toBe('free')
        ->and($business->subscriptions()->exists())->toBeFalse();
})->with([['unpaid', 'active'], ['paid', 'incomplete']]);

it('ends a local trial immediately when canceled through the subscription endpoint', function () {
    $owner = User::factory()->create();
    $business = trialListing($owner);
    app(PaidTrialService::class)->start($owner, $business, 'standard');

    $this->actingAs($owner)->postJson(route('subscriptions.cancel'), ['business_id' => $business->id])->assertOk();

    expect(SubscriptionGating::getEffectiveTier($business->fresh()))->toBe('free')
        ->and(app(PaidTrialService::class)->isEligible($owner->fresh(), $business->fresh()))->toBeFalse();
});

it('does not downgrade an active subscription when an older subscription is canceled', function () {
    $owner = User::factory()->create();
    $business = trialListing($owner, ['subscription_tier' => 'pro', 'subscription_status' => 'active']);
    $business->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_current',
        'stripe_status' => 'active',
    ]);

    app(BusinessSubscriptionManager::class)->syncFromStripeSubscription($business, [
        'id' => 'sub_old',
        'status' => 'canceled',
    ]);

    expect(SubscriptionGating::getEffectiveTier($business->fresh()))->toBe('pro');
});

it('uses the current Stripe subscription when an older trial webhook arrives', function () {
    config(['cashier.webhook.secret' => 'whsec_test']);
    $user = User::factory()->create();
    $business = trialListing($user, [
        'stripe_id' => 'cus_out_of_order',
        'subscription_tier' => 'pro',
        'subscription_status' => 'trialing',
        'subscription_ends_at' => now()->subDay(),
    ]);
    $token = (string) Str::uuid();
    $current = [
        'id' => 'sub_out_of_order',
        'customer' => 'cus_out_of_order',
        'status' => 'active',
        'current_period_end' => now()->addMonth()->timestamp,
        'metadata' => ['checkout_token' => $token, 'tier' => 'pro', 'billing_cycle' => 'monthly'],
        'items' => ['data' => [['id' => 'si_out_of_order', 'price' => ['id' => 'price_pro', 'product' => 'prod_pro'], 'quantity' => 1]]],
    ];
    $subscriptions = Mockery::mock(SubscriptionService::class);
    $subscriptions->shouldReceive('retrieve')->once()->andReturn(StripeSubscription::constructFrom($current));
    $stripe = Mockery::mock(StripeClient::class);
    $stripe->shouldReceive('getService')->with('subscriptions')->andReturn($subscriptions);
    app()->bind(StripeClient::class, fn () => $stripe);
    $stale = [...$current, 'status' => 'trialing', 'trial_end' => now()->subDay()->timestamp];
    $body = json_encode(['type' => 'customer.subscription.created', 'data' => ['object' => $stale]]);
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$body}", 'whsec_test');

    $this->call('POST', '/api/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
    ], $body)->assertOk();

    expect($business->fresh()->subscription_status)->toBe('active')
        ->and(SubscriptionGating::getEffectiveTier($business->fresh()))->toBe('pro');
});
