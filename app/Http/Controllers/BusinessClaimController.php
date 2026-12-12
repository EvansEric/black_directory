<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessClaim;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BusinessClaimController extends Controller
{
    public function create(Business $business): View
    {
        abort_if($business->is_claimed, 404);

        return view('businesses.claim', compact('business'));
    }

    public function store(Request $request, Business $business): RedirectResponse
    {
        abort_unless($request->user()->hasVerifiedEmail(), 403, 'Verify your email address before requesting a claim.');
        $data = $request->validate(['message' => ['required', 'string', 'min:20', 'max:2000']]);

        DB::transaction(function () use ($business, $request, $data): void {
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);
            abort_if($business->is_claimed, 404);
            BusinessClaim::query()->updateOrCreate(
                ['business_id' => $business->id, 'user_id' => $request->user()->id],
                ['message' => $data['message'], 'status' => 'pending'],
            );
        });

        return redirect()->route('businesses.claim.create', $business)
            ->with('status', 'Your claim request was submitted for administrator review.');
    }
}
