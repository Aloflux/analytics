<?php

namespace App\Services\Analytics;

use App\Models\Site;
use Illuminate\Support\Facades\Cache;

/**
 * Maps the host a tracker reports to the Site that should receive the hit.
 *
 * Resolution order for "shop.eu.example.com":
 *   1. a site registered exactly as shop.eu.example.com
 *   2. eu.example.com, if that site has include_subdomains on
 *   3. example.com,    if that site has include_subdomains on
 * so a dedicated subdomain site always wins over a parent catch-all.
 *
 * Lookups are cached per host. Every cache key embeds a generation number
 * that is bumped whenever a site is created, edited, or deleted, so a
 * changed domain or subdomain setting takes effect immediately.
 */
class CollectSiteCache
{
    private const GENERATION_KEY = 'analytics:site-cache-generation';

    public static function resolve(string $host): ?Site
    {
        $host = Site::normalizeDomain($host);

        if ($host === '') {
            return null;
        }

        $key = 'analytics:site-by-host:'.self::generation().':'.$host;
        $cached = Cache::get($key);

        if ($cached instanceof Site) {
            return $cached;
        }

        $site = self::lookup($host);

        if ($site) {
            Cache::put($key, $site, now()->addMinutes(10));
        }

        return $site;
    }

    public static function forget(): void
    {
        Cache::forever(self::GENERATION_KEY, self::generation() + 1);
    }

    private static function lookup(string $host): ?Site
    {
        $candidates = self::candidates($host);

        $sites = Site::query()->whereIn('domain', $candidates)->get()->keyBy('domain');

        foreach ($candidates as $index => $candidate) {
            $site = $sites->get($candidate);

            if ($site && ($index === 0 || $site->include_subdomains)) {
                return $site;
            }
        }

        return null;
    }

    /**
     * "a.b.example.com" → ["a.b.example.com", "b.example.com", "example.com"].
     * Single-label suffixes ("com") are never candidates.
     *
     * @return array<int, string>
     */
    private static function candidates(string $host): array
    {
        $labels = explode('.', $host);
        $candidates = [];

        while (count($labels) >= 2) {
            $candidates[] = implode('.', $labels);
            array_shift($labels);
        }

        return $candidates ?: [$host];
    }

    private static function generation(): int
    {
        return (int) Cache::get(self::GENERATION_KEY, 0);
    }
}
