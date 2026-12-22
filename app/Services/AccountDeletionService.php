<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AccountDeletionService
{
    public function __construct(
        private BusinessDeletionService $businesses,
        private BusinessSubscriptionManager $subscriptions,
    ) {}

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $businesses = $user->businesses()->orderBy('id')->lockForUpdate()->get();

            if (filled($user->pending_stripe_session_id) && $user->pending_plan_ends_at === null) {
                $secret = config('cashier.secret');

                if (! is_string($secret) || blank($secret) || str_ends_with($secret, '...')) {
                    throw new HttpException(503, 'Stripe is not configured. Your account has not been deleted.');
                }

                if (! $this->subscriptions->cancelPendingPlan($user)) {
                    throw new HttpException(502, 'Stripe could not cancel your pending subscription. Your account has not been deleted.');
                }
            }

            foreach ($businesses as $business) {
                $this->businesses->cancelSubscriptions($business);
            }

            foreach ($businesses as $business) {
                $this->businesses->deleteRecords($business);
            }

            if ($user->avatar && ! str_starts_with($user->avatar, 'http')) {
                Storage::disk('public')->delete($user->avatar);
            }

            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        });
    }
}
