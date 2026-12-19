<?php

namespace App\Services;

use App\Models\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Subscription;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BusinessDeletionService
{
    public function delete(Business $business): void
    {
        $this->cancelSubscriptions($business);

        DB::transaction(fn () => $this->deleteRecords($business));
    }

    public function cancelSubscriptions(Business $business): void
    {
        $subscriptions = Subscription::query()
            ->where('business_id', $business->id)
            ->whereNotIn('stripe_status', ['canceled', 'incomplete_expired'])
            ->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        $secret = config('cashier.secret');

        if (! is_string($secret) || blank($secret) || str_ends_with($secret, '...')) {
            throw new HttpException(503, 'Stripe is not configured. The listing has not been deleted.');
        }

        foreach ($subscriptions as $subscription) {
            try {
                $subscription->cancelNow();
            } catch (ApiErrorException $exception) {
                Log::error('Stripe subscription cancellation during listing deletion failed.', [
                    'business_id' => $business->id,
                    'subscription_id' => $subscription->id,
                    'exception' => $exception,
                ]);

                throw new HttpException(502, 'Stripe could not cancel the subscription. The listing has not been deleted.', $exception);
            }
        }
    }

    public function deleteRecords(Business $business): void
    {
        $subscriptionIds = $business->subscriptions()->pluck('id');
        DB::table('subscription_items')->whereIn('subscription_id', $subscriptionIds)->delete();
        $business->subscriptions()->delete();
        $business->delete();
    }
}
