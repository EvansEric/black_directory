<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BusinessReverificationController extends Controller
{
    public function __invoke(Request $request, Business $business): RedirectResponse
    {
        abort_unless($request->user()?->id === $business->user_id, 403);
        abort_unless($business->verificationExpired(), 422);

        if ($business->reverification_requested_at === null) {
            $business->forceFill(['reverification_requested_at' => now()])->save();
        }

        return redirect()->route('profile')->with('status', 'Your re-verification request has been submitted.');
    }
}
