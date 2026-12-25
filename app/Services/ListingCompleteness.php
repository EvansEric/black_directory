<?php

namespace App\Services;

use App\Models\Business;

class ListingCompleteness
{
    /** @return array{score:int,missing:list<string>,complete:list<string>} */
    public function evaluate(Business $business): array
    {
        $checks = [
            'Business image' => filled($business->image) && $business->image !== Business::DEFAULT_IMAGE_PATH,
            'Description' => filled($business->description),
            'Phone number' => filled($business->phone),
            'Website or custom link' => filled($business->website) || filled($business->custom_slug),
            'Address' => filled($business->address) && filled($business->city) && filled($business->state),
            'Map location' => $business->latitude !== null && $business->longitude !== null,
            'Category' => filled($business->category),
            'Social link' => collect([$business->facebook_url, $business->instagram_url, $business->x_url, $business->tiktok_url])->contains(fn (?string $value): bool => filled($value)),
            'Video spotlight' => is_array($business->youtube_videos) && count($business->youtube_videos) > 0,
            'Community perk' => filled($business->perk_title),
        ];

        $complete = [];
        $missing = [];
        foreach ($checks as $label => $passed) {
            if ($passed) {
                $complete[] = $label;
            } else {
                $missing[] = $label;
            }
        }

        $score = (int) round((count($complete) / count($checks)) * 100);

        return compact('score', 'missing', 'complete');
    }
}
