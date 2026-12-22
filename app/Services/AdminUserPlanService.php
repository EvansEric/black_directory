<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AdminUserPlanService
{
    /**
     * Apply a complimentary tier to every verified listing owned by a user.
     */
    public function upgrade(User $user, string $tier): void
    {
        if (! in_array($tier, [SubscriptionGating::TIER_STANDARD, SubscriptionGating::TIER_PRO], true)) {
            throw new HttpException(422, 'Choose a valid upgrade tier.');
        }

        if ($user->is_admin) {
            throw new HttpException(422, 'Admin accounts already have unrestricted access.');
        }

        $currentTier = SubscriptionGating::getOwnerTier($user);
        $priority = [
            SubscriptionGating::TIER_FREE => 0,
            SubscriptionGating::TIER_STANDARD => 1,
            SubscriptionGating::TIER_PRO => 2,
        ];

        if ($priority[$tier] <= $priority[$currentTier]) {
            throw new HttpException(409, "{$user->name} already has this tier or a higher one.");
        }

        DB::transaction(function () use ($user, $tier): void {
            $user->forceFill(['complimentary_plan_tier' => $tier])->save();

            $this->applyComplimentaryPlanTo($user);
        });
    }

    public function remove(User $user): void
    {
        if ($user->is_admin) {
            throw new HttpException(422, 'Admin accounts already have unrestricted access.');
        }

        if (SubscriptionGating::complimentaryTier($user) === SubscriptionGating::TIER_FREE) {
            throw new HttpException(409, "{$user->name} has no complimentary tier to remove.");
        }

        DB::transaction(function () use ($user): void {
            $user->forceFill(['complimentary_plan_tier' => null])->save();

            $user->businesses()
                ->whereNull('billing_cycle')
                ->where('subscription_status', '!=', 'local_trial')
                ->whereDoesntHave('subscriptions')
                ->update([
                    'subscription_tier' => SubscriptionGating::TIER_FREE,
                    'subscription_status' => 'active',
                    'subscription_ends_at' => null,
                ]);
        });
    }

    public function applyComplimentaryPlanTo(User $user): void
    {
        $tier = SubscriptionGating::complimentaryTier($user);

        if ($tier === SubscriptionGating::TIER_FREE) {
            return;
        }

        $user->businesses()
            ->where('is_verified', true)
            ->whereNull('billing_cycle')
            ->where('subscription_status', '!=', 'local_trial')
            ->whereDoesntHave('subscriptions')
            ->update([
                'subscription_tier' => $tier,
                'subscription_status' => 'active',
                'billing_cycle' => null,
                'subscription_ends_at' => null,
            ]);
    }
}
