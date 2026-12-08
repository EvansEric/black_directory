<?php

namespace App\Rules;

use App\Services\YouTubeVideo;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class YouTubeUrl implements ValidationRule
{
    public function __construct(private readonly YouTubeVideo $youtubeVideo) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $this->youtubeVideo->videoId($value) === null) {
            $fail('The :attribute must be a valid YouTube video URL.');
        }
    }
}
