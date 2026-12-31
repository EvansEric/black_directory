<?php

namespace App\Services;

use App\Models\Business;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use InvalidArgumentException;

class BusinessAnalytics
{
    public function __construct(private CookieConsent $consent) {}

    public const METRICS = [
        'profile_views' => 'Profile views',
        'website_clicks' => 'Website clicks',
        'call_clicks' => 'Call-button clicks',
        'saves' => 'New saves',
    ];

    public function record(Business $business, string $metric, Request $request): bool
    {
        if (! array_key_exists($metric, self::METRICS)) {
            throw new InvalidArgumentException('Unknown business analytics metric.');
        }

        $viewer = $request->user();
        if (! $this->consent->allowsAnalytics($request)
            || ! $business->isPubliclyVisible()
            || $viewer?->id === $business->user_id
            || $viewer?->is_admin
            || $request->isMethod('HEAD')
            || preg_match('/bot|crawler|spider|preview/i', (string) $request->userAgent())
            || str_contains((string) $request->header('Sec-Purpose'), 'prefetch')) {
            return true;
        }

        $date = now()->toDateString();
        $viewKey = 'business_analytics.views.'.$business->id;
        if ($metric === 'profile_views' && Session::get($viewKey) === $date) {
            return true;
        }

        $counts = array_fill_keys(array_keys(self::METRICS), 0);
        $counts[$metric] = 1;

        try {
            DB::table('business_analytics')->upsert(
                [['business_id' => $business->id, 'date' => $date, ...$counts]],
                ['business_id', 'date'],
                [$metric => DB::raw($metric.' + 1')],
            );
        } catch (QueryException $exception) {
            Log::warning('Business engagement could not be recorded.', [
                'business_id' => $business->id,
                'metric' => $metric,
                'exception' => $exception,
            ]);

            return false;
        }

        if ($metric === 'profile_views') {
            Session::put($viewKey, $date);
        }

        return true;
    }

    /** @return array<string, int> */
    public function totals(Business $business): array
    {
        $query = DB::table('business_analytics')
            ->where('business_id', $business->id)
            ->whereBetween('date', [now()->subDays(29)->toDateString(), now()->toDateString()]);

        foreach (array_keys(self::METRICS) as $metric) {
            $query->selectRaw("COALESCE(SUM({$metric}), 0) as {$metric}");
        }

        $row = $query->first();
        $totals = [];
        foreach (array_keys(self::METRICS) as $metric) {
            $totals[$metric] = (int) ($row->{$metric} ?? 0);
        }

        return $totals;
    }

    /**
     * @param  list<int>  $businessIds
     * @return array<int, int>
     */
    public function previewProfileViews(array $businessIds): array
    {
        return DB::table('business_analytics')
            ->whereIn('business_id', $businessIds)
            ->whereBetween('date', [now()->subDays(29)->toDateString(), now()->toDateString()])
            ->select('business_id')
            ->selectRaw('SUM(profile_views) as profile_views')
            ->groupBy('business_id')
            ->pluck('profile_views', 'business_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }
}
