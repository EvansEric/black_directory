<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireStripeWebhookSecret;
use App\Models\Business;
use App\Models\WorkflowNotification;
use App\Services\BusinessSubscriptionManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Http\Controllers\WebhookController as CashierWebhookController;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class StripeWebhookController extends CashierWebhookController
{
    public function __construct()
    {
        parent::__construct();
        $this->middleware(RequireStripeWebhookSecret::class);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function handleCustomerSubscriptionCreated(array $payload): Response
    {
        $payload = $this->refreshManagedSubscription($payload);
        $response = parent::handleCustomerSubscriptionCreated($payload);
        $this->syncBusiness($payload['data']['object']);

        return $response;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function handleCustomerSubscriptionUpdated(array $payload): Response
    {
        $payload = $this->refreshManagedSubscription($payload);
        $response = parent::handleCustomerSubscriptionUpdated($payload);
        $this->syncBusiness($payload['data']['object']);

        return $response ?? $this->successMethod();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function handleCustomerSubscriptionDeleted(array $payload): Response
    {
        $payload = $this->refreshManagedSubscription($payload);
        $response = parent::handleCustomerSubscriptionDeleted($payload);

        if (($business = $this->findBusinessByStripeId($payload['data']['object']['customer'] ?? null))
            && ! app(BusinessSubscriptionManager::class)->hasOtherActiveSubscription($business, $payload['data']['object']['id'] ?? null)) {
            $business->update([
                'subscription_status' => 'canceled',
                'subscription_tier' => 'free',
            ]);

            Log::info('Subscription canceled.', ['business_id' => $business->id, 'status' => 'canceled']);
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaymentFailed(array $payload): Response
    {
        if (($business = $this->findBusinessByStripeId($payload['data']['object']['customer'] ?? null))
            && ! app(BusinessSubscriptionManager::class)->hasOtherActiveSubscription($business, $payload['data']['object']['subscription'] ?? null)) {
            DB::transaction(function () use ($business): void {
                $business = Business::query()->lockForUpdate()->findOrFail($business->id);
                if ($business->subscription_status !== 'past_due') {
                    $business->update(['subscription_status' => 'past_due']);
                    WorkflowNotification::create([
                        'user_id' => $business->user_id,
                        'type' => 'payment_failed',
                        'business_name' => $business->name,
                    ]);
                }
            });
            Log::warning('Subscription payment failed.', ['business_id' => $business->id, 'status' => 'past_due']);
        }

        return $this->successMethod();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function handleCheckoutSessionCompleted(array $payload): Response
    {
        $object = $payload['data']['object'];

        if (($object['mode'] ?? null) === 'subscription'
            && ($business = $this->findBusinessByStripeId($object['customer'] ?? null))) {
            if (! app(BusinessSubscriptionManager::class)->syncFromCheckoutSession($business, $object['id'])) {
                abort(503, 'Stripe checkout could not be synchronized.');
            }
        }

        return $this->successMethod();
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    protected function syncBusiness(array $subscription): void
    {
        $business = $this->findBusinessByStripeId($subscription['customer'] ?? null);

        if ($business) {
            app(BusinessSubscriptionManager::class)->syncFromStripeSubscription($business, $subscription);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function refreshManagedSubscription(array $payload): array
    {
        $subscription = $payload['data']['object'];
        if (blank($subscription['metadata']['checkout_token'] ?? null)) {
            return $payload;
        }

        try {
            $current = Cashier::stripe()->subscriptions->retrieve($subscription['id'], [])->toArray();
        } catch (ApiErrorException $exception) {
            Log::warning('Stripe subscription reconciliation failed.', ['subscription_id' => $subscription['id'], 'exception' => $exception]);

            throw new HttpException(503, 'Stripe subscription could not be synchronized.', $exception);
        }

        abort_unless(
            ($current['id'] ?? null) === $subscription['id']
                && ($current['customer'] ?? null) === ($subscription['customer'] ?? null),
            503,
            'Stripe subscription could not be synchronized.',
        );

        $payload['data']['object'] = $current;

        return $payload;
    }

    private function findBusinessByStripeId(mixed $stripeId): ?Business
    {
        if (! is_string($stripeId) || blank($stripeId)) {
            return null;
        }

        return Business::query()->where('stripe_id', $stripeId)->first();
    }
}
