<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessClaim;
use App\Models\User;
use App\Notifications\BusinessStatusChanged;
use App\Services\SubscriptionGating;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BusinessClaimController extends Controller
{
    public function index(): View
    {
        return view('admin.businesses.claims', [
            'claims' => BusinessClaim::query()->where('status', 'pending')->with(['business', 'user'])->oldest()->paginate(15),
        ]);
    }

    public function update(Request $request, BusinessClaim $claim): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])]]);

        DB::transaction(function () use ($claim, $data): void {
            $business = Business::query()->lockForUpdate()->findOrFail($claim->business_id);
            $claim = BusinessClaim::query()->lockForUpdate()->findOrFail($claim->id);
            abort_unless($claim->status === 'pending' && ! $business->is_claimed, 409);

            if ($data['decision'] === 'approve') {
                $user = User::query()->lockForUpdate()->findOrFail($claim->user_id);
                if (! $user->hasVerifiedEmail() || ! SubscriptionGating::canAddBusiness($user)) {
                    throw ValidationException::withMessages(['decision' => 'The requester must have a verified email and an available listing slot.']);
                }
                if ($business->stripe_id || $business->subscriptions()->exists()) {
                    throw ValidationException::withMessages(['decision' => 'A listing with billing records cannot be transferred through this claim flow.']);
                }
                $business->forceFill([
                    'user_id' => $user->id,
                    'is_claimed' => true,
                    'is_verified' => true,
                    'claim_token' => null,
                    'subscription_tier' => SubscriptionGating::TIER_FREE,
                    'subscription_status' => 'active',
                    'subscription_ends_at' => null,
                    'billing_cycle' => null,
                ])->save();
                BusinessClaim::query()->where('business_id', $business->id)->where('id', '!=', $claim->id)
                    ->where('status', 'pending')->update(['status' => 'rejected']);
            }

            $claim->update(['status' => $data['decision'] === 'approve' ? 'approved' : 'rejected']);
        });

        if ($data['decision'] === 'approve') {
            $business = Business::query()->with('user')->findOrFail($claim->business_id);
            $business->user?->notify(new BusinessStatusChanged($business));
        }

        return redirect()->route('admin.business-claims.index')->with('status', 'Claim decision saved.');
    }
}
