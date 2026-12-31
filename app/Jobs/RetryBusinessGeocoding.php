<?php

namespace App\Jobs;

use App\Models\Business;
use App\Services\Geocoder;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class RetryBusinessGeocoding implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function handle(Geocoder $geocoder): void
    {
        if (! config('services.geocoding.enabled')) {
            return;
        }

        if (! Cache::add('scheduled-geocoding:throttle', true, now()->addMinute())) {
            $this->release(60);

            return;
        }

        $business = DB::transaction(function (): ?Business {
            $business = Business::query()->publiclyVisible()
                ->where(fn ($query) => $query->whereNull('latitude')->orWhereNull('longitude'))
                ->where(fn ($query) => $query->whereNull('geocode_attempted_at')->orWhere('geocode_attempted_at', '<', now()->subWeek()))
                ->where(fn ($query) => $query->whereNotNull('city')->orWhereNotNull('location'))
                ->orderBy('geocode_attempted_at')->orderBy('id')->lockForUpdate()->first();
            if ($business) {
                DB::table($business->getTable())->where('id', $business->id)->update(['geocode_attempted_at' => now()]);
            }

            return $business;
        });

        if (! $business) {
            return;
        }

        $address = collect([$business->address, $business->address_unit, $business->city, $business->state, $business->zip])
            ->filter()->implode(', ');
        if ($address === '') {
            $address = (string) $business->location;
        }
        $coordinates = $geocoder->geocode($address);
        if ($coordinates === null) {
            Log::warning('Scheduled geocoding did not resolve a listing.', ['business_id' => $business->id]);

            return;
        }

        $query = Business::query()->whereKey($business->id)
            ->where(fn ($query) => $query->whereNull('latitude')->orWhereNull('longitude'));
        foreach (['address', 'address_unit', 'city', 'state', 'zip', 'location'] as $field) {
            $query->where($field, $business->{$field});
        }
        $query->toBase()->update($coordinates);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Scheduled geocoding job failed.', ['exception' => $exception]);
    }
}
