<?php

namespace App\Vod;

final class EmbeddedVideo
{
    public const PROVIDER = 'embed';

    /** @return list<string> */
    public static function hosts(): array
    {
        return array_values(array_filter(array_map(strtolower(...), config('cine.embed_hosts', [])),
            fn (string $host) => str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false));
    }

    /** @return array{url: string, origin: string}|null */
    public static function resolve(string $url, string $siteHost): ?array
    {
        if (str_contains($url, '\\') || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return null;
        }

        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (strtolower($parts['scheme'] ?? '') !== 'https' || $host === strtolower($siteHost)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || ! in_array($host, self::hosts(), true)) {
            return null;
        }

        $origin = 'https://'.$host;
        $url = $origin.($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');

        return strlen($url) <= 2048 ? compact('url', 'origin') : null;
    }
}
