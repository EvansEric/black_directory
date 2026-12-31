<?php

namespace App\Services;

use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Subscription;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BusinessSubscriptionManager
{
    public function selectFreePlan(Business $business): void
    {
        DB::transaction(function () use ($business): void {
            $user = User::query()->lockForUpdate()->findOrFail($business->user_id);
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);
            abort_unless($business->user_id === $user->id, 409, 'The listing owner has changed.');
            $this->ensureNoPendingCheckout($business);

            $subscription = $business->subscription('default');

            if ($subscription && $subscription->valid()) {
                try {
                    $subscription->cancel();
                } catch (ApiErrorException $exception) {
                    Log::error('Stripe subscription cancellation error: '.$exception->getMessage(), [
                        'business_id' => $business->id,
                        'tier' => SubscriptionGating::TIER_FREE,
                    ]);

                    throw new HttpException(502, 'Stripe could not cancel the subscription. Please try again.', $exception);
                }

                // Keep the paid tier until the period the customer already paid for ends.
                $business->update([
                    'subscription_status' => 'canceled',
                    'subscription_ends_at' => $subscription->ends_at,
                ]);

                return;
            }
            $business->update([
                'subscription_tier' => SubscriptionGating::TIER_FREE,
                'subscription_status' => 'active',
                'billing_cycle' => null,
                'subscription_ends_at' => null,
            ]);
        });
    }

    private function checkoutPriceId(string $tier, string $cycle): string
    {
        $priceId = config("services.stripe.prices.{$tier}.{$cycle}");
        $stripeSecret = config('cashier.secret');

        if (blank($stripeSecret) || str_ends_with((string) $stripeSecret, '...')) {
            abort(503, 'Stripe checkout is not configured. Add STRIPE_SECRET to your environment.');
        }

        if (! is_string($priceId) || blank($priceId) || str_ends_with($priceId, '...')) {
            abort(503, "Stripe price is not configured for the {$tier} {$cycle} plan.");
        }

        return $priceId;
    }

    /**
     * Account-level checkout cannot identify a verified listing to charge for.
     *
     * @return array{url: string, id: string}
     */
    public function createAccountCheckout(User $user, string $tier, string $cycle): array
    {
        throw new HttpException(409, 'Create a business listing and wait for verification before starting a paid plan.');
    }

    /**
     * Confirm a paid account-level checkout, then attach it to the user's first
     * listing if they already have one (otherwise it waits for their first listing).
     */
    public function recordAccountCheckout(User $user, string $sessionId): bool
    {
        if (! SubscriptionGating::ownerHasVerifiedBusiness($user)) {
            return false;
        }

        $session = $this->retrieveAccountSession($user, $sessionId);

        if ($session === null) {
            return false;
        }

        $user->forceFill([
            'pending_stripe_session_id' => $sessionId,
            'pending_plan_tier' => $session['tier'],
            'pending_billing_cycle' => $session['cycle'],
            'pending_plan_ends_at' => null,
        ])->save();

        $business = $user->businesses()->first();

        if ($business) {
            $this->claimPendingPlan($user, $business);
        }

        return true;
    }

    /**
     * Downgrade a paid plan that is still waiting for a listing: it keeps running
     * until the period already paid for ends, then lapses to Free.
     */
    public function cancelPendingPlan(User $user): bool
    {
        $session = filled($user->pending_stripe_session_id)
            ? $this->retrieveAccountSession($user, $user->pending_stripe_session_id)
            : null;

        if ($session === null) {
            return false;
        }

        try {
            $updated = Cashier::stripe()->subscriptions->update($session['subscription']['id'], ['cancel_at_period_end' => true])->toArray();
        } catch (\Throwable $exception) {
            Log::error('Stripe pending plan cancellation error: '.$exception->getMessage(), ['user_id' => $user->id]);

            throw new HttpException(502, 'Stripe could not cancel the subscription. Please try again.', $exception);
        }

        $periodEnd = $updated['current_period_end'] ?? $updated['items']['data'][0]['current_period_end'] ?? null;

        $user->forceFill(['pending_plan_ends_at' => is_int($periodEnd) ? Carbon::createFromTimestamp($periodEnd) : now()])->save();

        return true;
    }

    /**
     * Attach the user's paid-but-unassigned plan to a listing.
     */
    public function claimPendingPlan(User $user, Business $business): bool
    {
        if (! $business->is_verified || $business->user_id !== $user->getKey()) {
            return false;
        }

        $sessionId = $user->pending_stripe_session_id;

        if (blank($sessionId)) {
            return false;
        }

        $session = $this->retrieveAccountSession($user, $sessionId);

        if ($session === null) {
            return false;
        }

        $subscription = $session['subscription'];
        $business->forceFill(['stripe_id' => $session['customer']])->save();

        $metadata = array_filter([
            'tier' => $session['tier'],
            'billing_cycle' => $session['cycle'],
        ], fn (?string $value): bool => $value !== null && $value !== '');

        $existingMetadata = $subscription['metadata'] ?? [];
        $subscription['metadata'] = $metadata + (is_array($existingMetadata) ? $existingMetadata : []);

        $this->recordCashierSubscription($business, $subscription);
        $this->syncFromStripeSubscription($business, $subscription);

        $user->forceFill(['pending_stripe_session_id' => null, 'pending_plan_tier' => null, 'pending_billing_cycle' => null, 'pending_plan_ends_at' => null])->save();

        return true;
    }

    /**
     * @return array{customer: string, subscription: array<string, mixed>, tier: string|null, cycle: string|null}|null
     */
    private function retrieveAccountSession(User $user, string $sessionId): ?array
    {
        try {
            $session = Cashier::stripe()->checkout->sessions->retrieve($sessionId, ['expand' => ['subscription']])->toArray();
        } catch (\Throwable $exception) {
            Log::error('Stripe account session lookup failed: '.$exception->getMessage(), ['user_id' => $user->id]);

            return null;
        }

        $subscription = $session['subscription'] ?? null;
        $customer = $session['customer'] ?? null;

        if (($session['metadata']['user_id'] ?? null) !== (string) $user->id
            || ($session['mode'] ?? null) !== 'subscription'
            || ! is_array($subscription)
            || ! is_string($customer)) {
            return null;
        }

        return [
            'customer' => $customer,
            'subscription' => $subscription,
            'tier' => $session['metadata']['tier'] ?? null,
            'cycle' => $session['metadata']['billing_cycle'] ?? null,
        ];
    }

    /**
     * @return array{url: string, id: string}
     */
    public function createCheckout(Business $business, string $tier, string $cycle): array
    {
        abort_unless($business->is_verified, 409, 'This business must be verified before starting a paid plan.');

        $priceId = $this->checkoutPriceId($tier, $cycle);

        $this->reconcileExpiredCheckout($business->user);

        $reservation = DB::transaction(function () use ($business, $tier, $cycle): array {
            $user = User::query()->lockForUpdate()->findOrFail($business->user_id);
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);
            abort_unless($business->user_id === $user->id && $business->is_verified, 409, 'This listing is not eligible for checkout.');

            if (filled($user->checkout_token)) {
                if ($user->checkout_business_id === $business->id
                    && $user->checkout_tier === $tier
                    && $user->checkout_cycle === $cycle
                    && filled($user->checkout_session_id)
                    && filled($user->checkout_session_url)) {
                    return ['url' => $user->checkout_session_url, 'id' => $user->checkout_session_id];
                }

                abort(409, 'A checkout is already in progress. Complete or cancel it before starting another.');
            }

            $otherTrial = $user->businesses()->whereKeyNot($business->id)
                ->where('subscription_status', 'local_trial')
                ->where('subscription_ends_at', '>', now())
                ->exists();
            abort_if($otherTrial, 409, 'Subscribe from the listing with your active trial.');
            abort_if(
                $user->paid_trial_started_at?->copy()->addDays(30)->isFuture() && $business->subscription('default')?->valid(),
                409,
                'A subscription is already scheduled for this trial.',
            );

            $token = (string) Str::uuid();
            $expiresAt = now()->addMinutes(33);
            $user->forceFill([
                'checkout_token' => $token,
                'checkout_expires_at' => $expiresAt,
                'checkout_business_id' => $business->id,
                'checkout_tier' => $tier,
                'checkout_cycle' => $cycle,
                'checkout_session_id' => null,
                'checkout_session_url' => null,
            ])->save();

            return [
                'token' => $token,
                'expires_at' => $expiresAt->subMinute()->timestamp,
                'trial_ends_at' => $business->subscription_status === 'local_trial' && $business->subscription_ends_at?->isFuture()
                    ? $business->subscription_ends_at
                    : null,
            ];
        });

        if (isset($reservation['url'], $reservation['id'])) {
            return ['url' => $reservation['url'], 'id' => $reservation['id']];
        }

        $metadata = [
            'business_id' => (string) $business->id,
            'tier' => $tier,
            'billing_cycle' => $cycle,
            'checkout_token' => $reservation['token'],
        ];

        try {
            $builder = $business->newSubscription('default', $priceId)->withMetadata($metadata);
            $trialEndsAt = $reservation['trial_ends_at'];
            if ($trialEndsAt && $trialEndsAt->greaterThan(now()->addHours(48)->addMinute())) {
                $builder->trialUntil($trialEndsAt);
            } elseif ($trialEndsAt) {
                $builder->anchorBillingCycleOn($trialEndsAt)->noProrate();
            }

            $checkout = $builder->checkout([
                'success_url' => route('subscriptions.success', ['business' => $business->id]).'?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => url('/?subscription=canceled&business_id='.$business->id),
                'metadata' => $metadata,
                'managed_payments' => ['enabled' => false],
                'payment_method_types' => ['card', 'link'],
                'payment_method_collection' => 'always',
                'expires_at' => $reservation['expires_at'],
            ]);

            $session = $checkout->toArray();
            $url = $session['url'] ?? null;
            $id = $session['id'] ?? null;

            if (! is_string($url) || ! is_string($id)) {
                throw new \UnexpectedValueException('Stripe returned an incomplete checkout session.');
            }

            User::query()->whereKey($business->user_id)->where('checkout_token', $reservation['token'])->update([
                'checkout_session_id' => $id,
                'checkout_session_url' => Crypt::encryptString($url),
            ]);

            return ['url' => $url, 'id' => $id];
        } catch (ApiErrorException|\UnexpectedValueException $exception) {
            Log::error('Stripe checkout error.', [
                'business_id' => $business->id,
                'tier' => $tier,
                'billing_cycle' => $cycle,
                'exception_class' => $exception::class,
            ]);

            throw new HttpException(502, 'Stripe could not confirm checkout. Wait for the pending checkout to expire, then cancel it before retrying.', $exception);
        }
    }

    public function ensureNoPendingCheckout(Business $business): void
    {
        abort_if(
            $business->user()->where('checkout_business_id', $business->id)->whereNotNull('checkout_token')->exists(),
            409,
            'Complete or cancel the pending checkout before changing this listing.',
        );
    }

    public function hasOtherActiveSubscription(Business $business, mixed $subscriptionId): bool
    {
        return is_string($subscriptionId)
            && $business->subscriptions()
                ->where('stripe_id', '!=', $subscriptionId)
                ->whereIn('stripe_status', ['active', 'trialing'])
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->exists();
    }

    public function reconcileExpiredCheckout(User $user): void
    {
        $user->refresh();
        if (blank($user->checkout_token) || $user->checkout_expires_at?->isFuture()) {
            return;
        }

        $this->cancelPendingCheckout($user);
    }

    public function cancelPendingCheckout(User $user): void
    {
        $user->refresh();
        if (blank($user->checkout_token)) {
            return;
        }

        abort_unless($user->checkout_expires_at !== null, 409, 'The previous checkout could not be confirmed. Contact support.');
        $business = $user->businesses()->find($user->checkout_business_id);
        abort_unless($business !== null, 409, 'The previous checkout could not be confirmed. Contact support.');

        if (blank($user->checkout_session_id)) {
            abort_if($user->checkout_expires_at->isFuture(), 409, 'The previous checkout is still being processed. Please try again after it expires.');

            if (blank($business->stripe_id)) {
                $this->finishCheckout($business, $user->checkout_token);

                return;
            }

            try {
                $sessions = Cashier::stripe()->checkout->sessions->all([
                    'customer' => $business->stripe_id,
                    'created' => ['gte' => $user->checkout_expires_at->copy()->subMinutes(38)->timestamp],
                    'limit' => 100,
                ]);
                $matches = [];
                foreach ($sessions->autoPagingIterator() as $session) {
                    if (($session->metadata->checkout_token ?? null) === $user->checkout_token) {
                        $matches[] = $session->id;
                    }
                }
            } catch (ApiErrorException $exception) {
                Log::warning('Stripe checkout lookup failed.', ['user_id' => $user->id, 'exception' => $exception]);

                throw new HttpException(502, 'Stripe could not confirm the previous checkout. Please try again.', $exception);
            }

            abort_if(count($matches) > 1, 409, 'Multiple checkout sessions need review. Contact support.');
            if ($matches === []) {
                $this->finishCheckout($business, $user->checkout_token);

                return;
            }

            $user->checkout_session_id = $matches[0];
        }

        try {
            $session = Cashier::stripe()->checkout->sessions->retrieve($user->checkout_session_id)->toArray();
        } catch (ApiErrorException $exception) {
            Log::warning('Stripe checkout reconciliation failed.', ['user_id' => $user->id, 'exception' => $exception]);

            throw new HttpException(502, 'Stripe could not confirm the previous checkout. Please try again.', $exception);
        }

        abort_unless(
            ($session['metadata']['checkout_token'] ?? null) === $user->checkout_token
                && ($session['metadata']['business_id'] ?? null) === (string) $business->id
                && ($session['customer'] ?? null) === $business->stripe_id,
            409,
            'The previous checkout could not be confirmed. Contact support.',
        );

        if (($session['status'] ?? null) === 'complete' && $this->syncFromCheckoutSession($business, $user->checkout_session_id)) {
            abort(409, 'Checkout was already completed and your subscription has been updated.');
        }

        if (($session['status'] ?? null) === 'open') {
            try {
                $session = Cashier::stripe()->checkout->sessions->expire($user->checkout_session_id)->toArray();
            } catch (ApiErrorException $exception) {
                Log::warning('Stripe checkout cancellation failed.', ['user_id' => $user->id, 'exception' => $exception]);

                throw new HttpException(502, 'Stripe could not cancel the pending checkout. Please try again.', $exception);
            }
        }

        abort_unless(($session['status'] ?? null) === 'expired', 409, 'The previous checkout is still being processed. Please try again later.');
        $this->finishCheckout($business, $user->checkout_token);
    }

    private function finishCheckout(Business $business, mixed $token): void
    {
        if (! is_string($token) || $token === '') {
            return;
        }

        User::query()->whereKey($business->user_id)->where('checkout_token', $token)->update([
            'checkout_token' => null,
            'checkout_expires_at' => null,
            'checkout_business_id' => null,
            'checkout_tier' => null,
            'checkout_cycle' => null,
            'checkout_session_id' => null,
            'checkout_session_url' => null,
        ]);
    }

    /**
     * Mirror a Stripe subscription object onto the business's tier columns.
     *
     * @param  array<string, mixed>  $subscription
     */
    public function syncFromStripeSubscription(Business $business, array $subscription): void
    {
        if (! $business->is_verified) {
            $business->update([
                'subscription_tier' => SubscriptionGating::TIER_FREE,
                'subscription_status' => 'active',
                'billing_cycle' => null,
                'subscription_ends_at' => null,
            ]);

            return;
        }

        if (in_array($subscription['status'] ?? null, ['canceled', 'incomplete_expired'], true)) {
            if ($this->hasOtherActiveSubscription($business, $subscription['id'] ?? null)) {
                return;
            }

            $business->update([
                'subscription_tier' => SubscriptionGating::TIER_FREE,
                'subscription_status' => 'canceled',
                'billing_cycle' => null,
                'subscription_ends_at' => null,
            ]);

            return;
        }

        $item = $subscription['items']['data'][0] ?? [];
        [$tier, $cycle] = $this->resolvePlan($item['price']['id'] ?? null)
            ?? [$subscription['metadata']['tier'] ?? null, $subscription['metadata']['billing_cycle'] ?? null];

        $data = ['subscription_status' => ($subscription['cancel_at_period_end'] ?? false) ? 'canceled' : ($subscription['status'] ?? 'active')];

        if (isset(SubscriptionGating::TIERS[$tier])) {
            $data['subscription_tier'] = $tier;
        } else {
            $data['subscription_tier'] = SubscriptionGating::TIER_FREE;
        }

        if ($cycle) {
            $data['billing_cycle'] = $cycle;
        }

        $periodEnd = ($subscription['status'] ?? null) === 'trialing'
            ? ($subscription['trial_end'] ?? null)
            : ($subscription['current_period_end'] ?? $item['current_period_end'] ?? null);
        if ($periodEnd) {
            $data['subscription_ends_at'] = date('Y-m-d H:i:s', $periodEnd);
        }

        $business->update($data);

        Log::info('Business subscription synchronized.', [
            'business_id' => $business->id,
            'status' => $data['subscription_status'],
            'tier' => $business->subscription_tier,
        ]);
    }

    /**
     * Confirm a completed Checkout Session with Stripe and sync the plan, so access
     * does not depend on the webhook arriving first.
     */
    public function syncFromCheckoutSession(Business $business, string $sessionId): bool
    {
        try {
            $session = Cashier::stripe()->checkout->sessions->retrieve($sessionId, [
                'expand' => ['subscription'],
            ])->toArray();
        } catch (\Throwable $exception) {
            Log::error('Stripe checkout session lookup failed: '.$exception->getMessage(), ['business_id' => $business->id]);

            return false;
        }

        $subscription = $session['subscription'] ?? null;

        if (($session['metadata']['business_id'] ?? null) !== (string) $business->id
            || ($session['mode'] ?? null) !== 'subscription'
            || ($session['status'] ?? null) !== 'complete'
            || ! in_array($session['payment_status'] ?? null, ['paid', 'no_payment_required'], true)
            || ($session['customer'] ?? null) !== $business->stripe_id
            || ! is_array($subscription)
            || ! in_array($subscription['status'] ?? null, ['active', 'trialing', 'canceled', 'incomplete_expired'], true)) {
            return false;
        }

        $subscription['metadata'] = array_filter([
            'tier' => $session['metadata']['tier'] ?? null,
            'billing_cycle' => $session['metadata']['billing_cycle'] ?? null,
        ]) + ($subscription['metadata'] ?? []);

        $this->recordCashierSubscription($business, $subscription);
        $this->syncFromStripeSubscription($business, $subscription);
        $this->finishCheckout($business, $session['metadata']['checkout_token'] ?? null);

        return true;
    }

    /**
     * Cashier normally records this from the webhook; do it here too so the
     * checkout return path leaves the business with a cancellable subscription.
     *
     * @param  array<string, mixed>  $subscription
     */
    public function recordCashierSubscription(Business $business, array $subscription): void
    {
        $item = $subscription['items']['data'][0] ?? [];
        $priceId = $item['price']['id'] ?? null;

        $record = Subscription::query()->updateOrCreate(
            ['stripe_id' => $subscription['id']],
            [
                'business_id' => $business->getKey(),
                'type' => 'default',
                'stripe_status' => $subscription['status'] ?? 'active',
                'stripe_price' => $priceId,
                'quantity' => $item['quantity'] ?? 1,
                'trial_ends_at' => isset($subscription['trial_end']) ? Carbon::createFromTimestamp($subscription['trial_end']) : null,
                'ends_at' => null,
            ],
        );

        if (isset($item['id'])) {
            $record->items()->updateOrCreate(
                ['stripe_id' => $item['id']],
                [
                    'stripe_product' => $item['price']['product'] ?? null,
                    'stripe_price' => $priceId,
                    'quantity' => $item['quantity'] ?? 1,
                ],
            );
        }
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    public function resolvePlan(?string $priceId): ?array
    {
        if (blank($priceId)) {
            return null;
        }

        $matches = [];

        foreach (config('services.stripe.prices', []) as $tier => $cycles) {
            foreach ($cycles as $cycle => $id) {
                if ($id === $priceId) {
                    $matches[] = [$tier, $cycle];
                }
            }
        }

        // A price shared by several plans cannot identify one; callers fall back to checkout metadata.
        if (count($matches) === 1) {
            return $matches[0];
        }

        return null;
    }

    public function cancel(Business $business): Business
    {
        return DB::transaction(function () use ($business): Business {
            $user = User::query()->lockForUpdate()->findOrFail($business->user_id);
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);
            abort_unless($business->user_id === $user->id, 409, 'The listing owner has changed.');
            $this->ensureNoPendingCheckout($business);

            if ($business->subscription_status === 'local_trial') {
                $business->update([
                    'subscription_tier' => SubscriptionGating::TIER_FREE,
                    'subscription_status' => 'active',
                    'billing_cycle' => null,
                    'subscription_ends_at' => null,
                ]);

                return $business->refresh();
            }

            $subscription = $business->subscription('default');

            if ($subscription && $subscription->valid() && filled(config('cashier.secret'))) {
                try {
                    $subscription->cancel();
                } catch (ApiErrorException $exception) {
                    Log::error('Stripe cancellation error: '.$exception->getMessage(), [
                        'business_id' => $business->id,
                    ]);

                    throw new HttpException(502, 'Stripe could not cancel the subscription. Please try again.', $exception);
                }

                $business->update(['subscription_ends_at' => $subscription->ends_at]);
            }

            $business->update(['subscription_status' => 'canceled']);

            return $business->refresh();
        });
    }
}
