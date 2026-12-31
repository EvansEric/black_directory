<?php

namespace App\Services;

use App\Models\Business;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Geocoder
{
    public function __construct(
        private readonly bool $enabled = true,
        private readonly string $endpoint = 'https://nominatim.openstreetmap.org/search',
    ) {}

    /**
     * @return array{latitude: float, longitude: float}|null
     */
    public function geocode(string $address): ?array
    {
        if (! $this->enabled || blank($address)) {
            return null;
        }

        $cacheKey = 'geocoder.address.'.hash('sha256', $this->endpoint.'|'.trim($address));
        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        try {
            $response = $this->request(['q' => $address, 'format' => 'json', 'limit' => 1, 'countrycodes' => 'us']);
            if (! $response->successful()) {
                Log::warning('Geocoding provider returned an error.', ['status' => $response->status()]);

                return null;
            }
            $match = $response->json()[0] ?? null;
        } catch (\Throwable $exception) {
            Log::warning('Geocoding request failed.', ['exception_class' => $exception::class]);

            return null;
        }

        if (! isset($match['lat'], $match['lon']) || ! is_numeric($match['lat']) || ! is_numeric($match['lon'])) {
            return null;
        }

        $latitude = (float) $match['lat'];
        $longitude = (float) $match['lon'];
        if (! is_finite($latitude) || ! is_finite($longitude) || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return null;
        }

        $coordinates = ['latitude' => $latitude, 'longitude' => $longitude];
        Cache::put($cacheKey, $coordinates, now()->addDays(30));

        return $coordinates;
    }

    /**
     * Resolve a US zip code to its city name.
     */
    public function cityForZip(string $zip): ?string
    {
        return $this->lookupZip($zip)['city'] ?? null;
    }

    /**
     * @return array{latitude: float, longitude: float}|null
     */
    public function coordinatesForZip(string $zip): ?array
    {
        $found = $this->lookupZip($zip);

        return $found ? ['latitude' => $found['latitude'], 'longitude' => $found['longitude']] : null;
    }

    /**
     * Geocode a listing address, using its ZIP to correct a misspelled or outdated city.
     *
     * @return array{latitude: float, longitude: float}|null
     */
    public function geocodeListingAddress(?string $street, string $city, string $state, ?string $zip): ?array
    {
        $address = collect([$street, $city, $state, $zip])->filter()->implode(', ');
        $coordinates = $this->geocode($address);

        if ($coordinates || blank($zip) || ! preg_match('/^\d{5}$/', trim($zip))) {
            return $coordinates;
        }

        $zipData = $this->lookupZip(trim($zip));

        if (! $zipData) {
            return null;
        }

        $canonicalCity = $zipData['city'];

        if (filled($canonicalCity) && strcasecmp($canonicalCity, $city) !== 0) {
            $correctedAddress = collect([$street, $canonicalCity, $state, $zip])->filter()->implode(', ');
            $coordinates = $this->geocode($correctedAddress);
        } elseif (filled($street)) {
            $coordinates = $this->geocode(collect([$street, $state, $zip])->filter()->implode(', '));
        }

        return $coordinates ?? [
            'latitude' => $zipData['latitude'],
            'longitude' => $zipData['longitude'],
        ];
    }

    /**
     * Successful zip lookups are cached.
     *
     * @return array{latitude: float, longitude: float, city: ?string}|null
     */
    private function lookupZip(string $zip): ?array
    {
        if (! $this->enabled || ! preg_match('/^\d{5}$/', $zip)) {
            return null;
        }

        $key = "geocoder.zip.{$zip}";

        if ($cached = Cache::get($key)) {
            return $cached;
        }

        try {
            $response = $this->request(['postalcode' => $zip, 'format' => 'json', 'limit' => 1, 'addressdetails' => 1, 'countrycodes' => 'us']);
            if (! $response->successful()) {
                Log::warning('Geocoding provider returned an error.', ['status' => $response->status()]);

                return null;
            }
            $match = $response->json()[0] ?? null;
        } catch (\Throwable $exception) {
            Log::warning('ZIP geocoding request failed.', ['exception_class' => $exception::class]);

            return null;
        }

        if (! isset($match['lat'], $match['lon']) || ! is_numeric($match['lat']) || ! is_numeric($match['lon'])) {
            return null;
        }

        $latitude = (float) $match['lat'];
        $longitude = (float) $match['lon'];
        if (! is_finite($latitude) || ! is_finite($longitude) || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return null;
        }

        $address = $match['address'] ?? [];
        $found = [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'city' => $address['city'] ?? $address['town'] ?? $address['village'] ?? $address['hamlet'] ?? null,
        ];

        Cache::forever($key, $found);

        return $found;
    }

    /**
     * @return array{latitude: float, longitude: float}|null
     */
    public function locate(Business $business): ?array
    {
        if (filled($business->city) && filled($business->state)) {
            return $this->geocodeListingAddress(
                $business->address,
                $business->city,
                $business->state,
                $business->zip,
            );
        }

        return $this->geocode(collect([$business->address, $business->location])->filter()->implode(', '));
    }

    /** @param array<string, string|int> $parameters */
    private function request(array $parameters): Response
    {
        return Cache::lock('geocoding-provider-rate', 15)->block(10, function () use ($parameters): Response {
            $wait = (float) Cache::get('geocoding-provider-next', 0) - microtime(true);
            if ($wait > 0) {
                usleep((int) ceil($wait * 1_000_000));
            }
            Cache::put('geocoding-provider-next', microtime(true) + 1.05, 5);

            return Http::withUserAgent(config('app.name', 'Directory').' geocoder')
                ->timeout(5)
                ->get($this->endpoint, $parameters);
        });
    }
}
