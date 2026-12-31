<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Notifications\BusinessStatusChanged;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BusinessVerificationController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'verified', 'expired', 'requested', 'all'])],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $status = $validated['status'] ?? 'pending';
        $search = trim($validated['search'] ?? '');

        $businesses = Business::query()
            ->with('user')
            ->when($status === 'pending', fn ($query) => $query->where('is_verified', false))
            ->when($status === 'verified', fn ($query) => $query->where('is_verified', true))
            ->when($status === 'expired', fn ($query) => $query->where('is_verified', true)->where('verification_expires_at', '<=', now()))
            ->when($status === 'requested', fn ($query) => $query->whereNotNull('reverification_requested_at'))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('location', 'like', '%'.$search.'%')
                    ->orWhereHas('user', fn ($query) => $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%'));
            }))
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.businesses.index', compact('businesses', 'status', 'search'));
    }

    public function update(Request $request, Business $business): RedirectResponse
    {
        $validated = $request->validate([
            'is_verified' => ['required', 'boolean'],
            'verification_checks' => ['sometimes', 'array'],
            'verification_checks.*' => ['string', 'distinct', Rule::in(array_keys(Business::VERIFICATION_CHECKS))],
        ]);

        $verified = (bool) $validated['is_verified'];
        abort_if($verified && ! $business->is_claimed, 422, 'Approve an ownership claim before verifying this listing.');
        $statusChanged = $business->is_verified !== $verified;
        $business->is_verified = $verified;
        if ($verified) {
            $business->verification_expires_at = now()->addYear();
            $business->verification_checks = $validated['verification_checks'] ?? [];
        }
        $business->reverification_requested_at = null;
        $business->save();

        if ($statusChanged) {
            $business->user?->notify(new BusinessStatusChanged($business));
        }

        return redirect()->route('admin.businesses.index', ['status' => $verified ? 'pending' : 'verified'])
            ->with('status', $verified ? 'Business verified and visible in the directory.' : 'Verification removed. The business is no longer publicly visible.');
    }
}
