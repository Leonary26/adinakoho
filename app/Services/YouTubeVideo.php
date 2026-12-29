<?php

namespace App\Services;

class YouTubeVideo
{
    public static function id(?string $url): ?string
    {
        if (! is_string($url) || trim($url) === '') return null;
        $parts = parse_url(trim($url));
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) return null;
        $host = strtolower($parts['host']);
        if (! in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtu.be', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) return null;
        $path = trim($parts['path'] ?? '', '/');
        $query = [];
        $id = null;
        if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) $id = explode('/', $path)[0] ?? null;
        elseif ($path === 'watch') parse_str($parts['query'] ?? '', $query);
        if (isset($query['v'])) $id = $query['v'];
        if ($id === null && preg_match('~^(?:live|embed|shorts|v)/([A-Za-z0-9_-]{11})$~', $path, $match)) $id = $match[1];

        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
    }

    public static function embed(?string $url): ?string
    {
        $id = self::id($url);
        return $id ? 'https://www.youtube-nocookie.com/embed/'.$id.'?enablejsapi=1&playsinline=1&rel=0' : null;
    }
}
