<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\BusinessAnalytics;
use App\Services\SubscriptionGating;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class BusinessAnalyticsController extends Controller
{
    public function show(Request $request, Business $business, BusinessAnalytics $analytics): Response
    {
        abort_unless($request->user()?->id === $business->user_id, 403);
        abort_unless(SubscriptionGating::canAccessAnalytics($business), 403, 'Pro access and a verified listing are required for analytics.');

        return response()->view('businesses.analytics', [
            'business' => $business,
            'metrics' => BusinessAnalytics::METRICS,
            'totals' => $analytics->totals($business),
            'startsAt' => now()->subDays(29)->startOfDay(),
            'endsAt' => now(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Business $business, BusinessAnalytics $analytics): Response
    {
        abort_unless($business->is_verified || ! $business->is_claimed, 404);
        $data = $request->validate([
            'metric' => ['required', Rule::in(['website_clicks', 'call_clicks'])],
        ]);

        if ($data['metric'] === 'website_clicks') {
            abort_unless($business->canAccessCustomUrl() && filled($business->website), 422, 'This listing has no available website.');
        } else {
            abort_unless(filled($business->phone), 422, 'This listing has no phone number.');
        }

        abort_unless(
            $analytics->record($business, $data['metric'], $request),
            503,
            'Engagement tracking is temporarily unavailable.',
        );

        return response()->noContent();
    }
}
