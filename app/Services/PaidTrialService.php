<?php

namespace App\Services;

use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PaidTrialService
{
    public function isEligible(User $user, Business $business): bool
    {
        return ! $user->is_admin
            && $business->user_id === $user->id
            && $business->is_claimed
            && $business->is_verified
            && $user->paid_trial_started_at === null
            && blank($user->checkout_token)
            && blank($user->pending_stripe_session_id)
            && SubscriptionGating::getOwnerTier($user) === SubscriptionGating::TIER_FREE
            && ! $user->businesses()->whereHas('subscriptions', fn ($query) => $query
                ->whereNotIn('stripe_status', ['canceled', 'incomplete_expired']))->exists();
    }

    public function start(User $user, Business $business, string $tier): Business
    {
        if (! in_array($tier, [SubscriptionGating::TIER_STANDARD, SubscriptionGating::TIER_PRO], true)) {
            throw new HttpException(422, 'Choose a paid plan for your trial.');
        }

        return DB::transaction(function () use ($user, $business, $tier): Business {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);

            if ($business->user_id !== $user->id) {
                throw new HttpException(403, 'Unauthorized to manage this listing.');
            }

            if (! $this->isEligible($user, $business)) {
                throw new HttpException(409, 'This account is not eligible for a free trial.');
            }

            $startsAt = now();
            $user->forceFill(['paid_trial_started_at' => $startsAt])->save();
            $business->update([
                'subscription_tier' => $tier,
                'subscription_status' => 'local_trial',
                'subscription_ends_at' => $startsAt->addDays(30),
                'billing_cycle' => null,
            ]);

            return $business;
        });
    }
}
