<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GooglePlaces
{
    private const BASE_URL = 'https://places.googleapis.com/v1';

    /**
     * @return array<int, array{place_id: string, description: string, main_text: string, secondary_text: string}>
     */
    public function autocomplete(string $input, ?string $sessionToken = null): array
    {
        $response = $this->request(
            self::BASE_URL.'/places:autocomplete',
            'suggestions.placePrediction.place,suggestions.placePrediction.text,suggestions.placePrediction.structuredFormat',
            [
                'input' => $input,
                'includedRegionCodes' => ['US'],
                'sessionToken' => $sessionToken,
            ],
        );

        $suggestions = $response->json('suggestions', []);

        if (! is_array($suggestions)) {
            return [];
        }

        $results = [];

        foreach ($suggestions as $suggestion) {
            if (! is_array($suggestion) || ! is_array($suggestion['placePrediction'] ?? null)) {
                continue;
            }

            $prediction = $suggestion['placePrediction'];
            $place = str(is_string($prediction['place'] ?? null) ? $prediction['place'] : '')
                ->after('places/')
                ->toString();

            if (blank($place)) {
                continue;
            }

            $text = is_array($prediction['text'] ?? null) ? $prediction['text'] : [];
            $format = is_array($prediction['structuredFormat'] ?? null) ? $prediction['structuredFormat'] : [];
            $mainText = is_array($format['mainText'] ?? null) ? $format['mainText'] : [];
            $secondaryText = is_array($format['secondaryText'] ?? null) ? $format['secondaryText'] : [];

            $results[] = [
                'place_id' => $place,
                'description' => is_string($text['text'] ?? null) ? $text['text'] : '',
                'main_text' => is_string($mainText['text'] ?? null) ? $mainText['text'] : '',
                'secondary_text' => is_string($secondaryText['text'] ?? null) ? $secondaryText['text'] : '',
            ];
        }

        return $results;
    }

    /**
     * @return array{address: string, city: string, state: string, zip: string, latitude: float|null, longitude: float|null}
     */
    public function details(string $placeId, ?string $sessionToken = null): array
    {
        $response = $this->request(
            self::BASE_URL.'/places/'.rawurlencode($placeId),
            'addressComponents,location',
            $sessionToken ? ['sessionToken' => $sessionToken] : [],
            'GET',
        );

        $rawComponents = $response->json('addressComponents', []);
        $components = is_array($rawComponents) ? array_values(array_filter($rawComponents, 'is_array')) : [];

        $component = function (string $type, string $valueKey = 'longText') use ($components): string {
            foreach ($components as $item) {
                $types = $item['types'] ?? [];

                if (is_array($types) && in_array($type, $types, true) && is_string($item[$valueKey] ?? null)) {
                    return $item[$valueKey];
                }
            }

            return '';
        };

        $address = implode(' ', array_filter([
            $component('street_number'),
            $component('route'),
        ]));

        return [
            'address' => $address,
            'city' => $component('locality') ?: $component('sublocality') ?: $component('postal_town'),
            'state' => $component('administrative_area_level_1', 'shortText'),
            'zip' => $component('postal_code'),
            'latitude' => is_numeric($response->json('location.latitude')) ? (float) $response->json('location.latitude') : null,
            'longitude' => is_numeric($response->json('location.longitude')) ? (float) $response->json('location.longitude') : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function request(string $url, string $fieldMask, array $data, string $method = 'POST'): Response
    {
        $key = config('services.google_maps.key');

        if (blank($key)) {
            throw new HttpException(503, 'Google address autocomplete is not configured.');
        }

        $request = Http::withHeaders([
            'X-Goog-Api-Key' => $key,
            'X-Goog-FieldMask' => $fieldMask,
        ])->timeout(8);

        $data = array_filter($data, fn (mixed $value): bool => $value !== null && $value !== '');
        $response = $method === 'GET' ? $request->get($url, $data) : $request->post($url, $data);

        if (! $response->successful()) {
            Log::warning('Google Places request failed.', [
                'status' => $response->status(),
                'google_status' => $response->json('error.status'),
                'message' => $response->json('error.message'),
            ]);

            throw new HttpException(502, 'Address autocomplete is temporarily unavailable.');
        }

        return $response;
    }
}
