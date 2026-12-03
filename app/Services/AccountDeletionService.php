<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AccountDeletionService
{
    public function delete(User $user): void
    {
        foreach ($user->businesses as $business) {
            $subscription = $business->subscription('default');

            if ($subscription?->valid() && filled(config('cashier.secret'))) {
                try {
                    $subscription->cancelNow();
                } catch (\Throwable $exception) {
                    Log::error('Stripe subscription cancellation during account deletion failed.', [
                        'user_id' => $user->id,
                        'business_id' => $business->id,
                        'exception' => $exception,
                    ]);

                    throw new HttpException(502, 'Stripe could not cancel your subscription. Your account has not been deleted.', $exception);
                }
            }
        }

        DB::transaction(function () use ($user): void {
            foreach ($user->businesses as $business) {
                $subscriptionIds = DB::table('subscriptions')
                    ->where('business_id', $business->id)
                    ->pluck('id');
                DB::table('subscription_items')->whereIn('subscription_id', $subscriptionIds)->delete();
                DB::table('subscriptions')->whereIn('id', $subscriptionIds)->delete();

                $business->delete();
            }

            if ($user->avatar && ! str_starts_with($user->avatar, 'http')) {
                Storage::disk('public')->delete($user->avatar);
            }

            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        });
    }
}
