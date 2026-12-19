<?php

namespace App\Services;

class YouTubeVideo
{
    public function videoId(string $url): ?string
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        $path = trim($parts['path'] ?? '', '/');
        $id = null;

        if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
            $id = explode('/', $path)[0];
        } elseif (in_array($host, [
            'youtube.com',
            'www.youtube.com',
            'm.youtube.com',
            'youtube-nocookie.com',
            'www.youtube-nocookie.com',
        ], true)) {
            if ($path === 'watch') {
                parse_str($parts['query'] ?? '', $query);
                $id = is_string($query['v'] ?? null) ? $query['v'] : null;
            } elseif (preg_match('#^(?:embed|shorts|live)/([^/]+)#i', $path, $matches)) {
                $id = $matches[1];
            }
        }

        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) === 1
            ? $id
            : null;
    }

    /** @return list<string> */
    public function embedUrls(mixed $urls): array
    {
        return array_values(collect(is_array($urls) ? $urls : [])
            ->filter(fn (mixed $url): bool => is_string($url) && filled($url))
            ->map(fn (string $url): ?string => $this->videoId($url))
            ->filter()
            ->unique()
            ->take(3)
            ->map(fn (string $id): string => "https://www.youtube-nocookie.com/embed/{$id}?rel=0")
            ->values()
            ->all());
    }
}
