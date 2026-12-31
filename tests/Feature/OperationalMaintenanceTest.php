<?php

use App\Jobs\RetryBusinessGeocoding;
use App\Models\Business;
use App\Models\User;
use App\Services\Geocoder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function missingCoordinatesBusiness(array $attributes = []): Business
{
    return Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Missing coordinates',
        'category' => 'Dining & Food',
        'city' => 'Houston',
        'state' => 'TX',
        'address' => '123 Main St',
        'description' => 'A local business.',
        'is_verified' => true,
        ...$attributes,
    ]);
}

it('retries one public listing and leaves private listings alone', function () {
    config(['services.geocoding.enabled' => true]);
    Cache::forget('scheduled-geocoding:throttle');
    $private = missingCoordinatesBusiness(['is_verified' => false]);
    $public = missingCoordinatesBusiness();
    $lastUpdated = $public->updated_at;
    $geocoder = Mockery::mock(Geocoder::class);
    $geocoder->shouldReceive('geocode')->once()->andReturn(['latitude' => 29.76, 'longitude' => -95.36]);

    (new RetryBusinessGeocoding)->handle($geocoder);

    expect($public->fresh()->latitude)->toBe(29.76)
        ->and($public->fresh()->geocode_attempted_at)->not->toBeNull()
        ->and($public->fresh()->updated_at->equalTo($lastUpdated))->toBeTrue()
        ->and($private->fresh()->latitude)->toBeNull()
        ->and($private->fresh()->geocode_attempted_at)->toBeNull();
});

it('does not save coordinates if the address changes during lookup', function () {
    config(['services.geocoding.enabled' => true]);
    Cache::forget('scheduled-geocoding:throttle');
    $business = missingCoordinatesBusiness();
    $geocoder = Mockery::mock(Geocoder::class);
    $geocoder->shouldReceive('geocode')->once()->andReturnUsing(function () use ($business): array {
        $business->fresh()->update(['address' => '456 New St']);

        return ['latitude' => 29.76, 'longitude' => -95.36];
    });

    it('paces requests to the geocoding provider across lookups', function () {
        Cache::forget('geocoding-provider-next');
        $times = [];
        Http::fake(function () use (&$times) {
            $times[] = microtime(true);

            return Http::response([['lat' => '29.76', 'lon' => '-95.36']]);
        });

        $geocoder = new Geocoder;
        $geocoder->geocode('One rate-test address');
        $geocoder->geocode('Another rate-test address');

        expect($times)->toHaveCount(2)
            ->and($times[1] - $times[0])->toBeGreaterThanOrEqual(1.0);
    });

    (new RetryBusinessGeocoding)->handle($geocoder);
    expect($business->fresh()->latitude)->toBeNull()
        ->and($business->fresh()->geocode_attempted_at)->toBeNull();
});
