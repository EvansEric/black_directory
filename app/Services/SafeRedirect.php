<?php

namespace App\Services;

class SafeRedirect
{
    public function internal(?string $candidate, string $fallback = '/'): string
    {
        if (! is_string($candidate) || $candidate === '' || str_contains($candidate, '\\')) {
            return $fallback;
        }

        $parts = parse_url($candidate);

        if ($parts === false) {
            return $fallback;
        }

        if (isset($parts['host'])) {
            $application = parse_url((string) config('app.url'));

            if (($parts['scheme'] ?? null) !== ($application['scheme'] ?? null)
                || strtolower($parts['host']) !== strtolower($application['host'] ?? '')
                || $this->port($parts) !== $this->port($application)
                || isset($parts['user'])
                || isset($parts['pass'])) {
                return $fallback;
            }
        } elseif (! str_starts_with($candidate, '/') || str_starts_with($candidate, '//')) {
            return $fallback;
        }

        $path = $parts['path'] ?? '/';

        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return $fallback;
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /**
     * @param  array<string, mixed>  $parts
     */
    private function port(array $parts): int
    {
        return (int) ($parts['port'] ?? (($parts['scheme'] ?? null) === 'https' ? 443 : 80));
    }
}
