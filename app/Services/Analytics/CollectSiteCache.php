<?php

namespace App\Services\Analytics;

use App\Models\Site;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Maps the host a page was served from to every Site that should count it.
 *
 * For "shop.example.com":
 *   - a site registered exactly as shop.example.com always counts it
 *     (a subdomain added on its own is tracked as a separate website);
 *   - example.com also counts it, but only if that site's owner opted in
 *     to its subdomain traffic ("all", or shop.example.com is selected).
 * Either, both, or neither may match.
 *
 * Lookups are cached per host. Every cache key embeds a generation number
 * that is bumped whenever a site is created, edited, or deleted, so a
 * changed domain or subdomain setting takes effect immediately.
 */
class CollectSiteCache
{
    private const GENERATION_KEY = 'analytics:site-cache-generation';

    /** @return Collection<int, Site> exact match first, then parents */
    public static function targets(?string $host): Collection
    {
        $host = Site::normalizeDomain($host);

        if ($host === '') {
            return collect();
        }

        $key = 'analytics:sites-for-host:'.self::generation().':'.$host;
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return collect($cached);
        }

        $sites = self::lookup($host);

        if ($sites->isNotEmpty()) {
            Cache::put($key, $sites->all(), now()->addMinutes(10));
        }

        return $sites;
    }

    public static function forget(): void
    {
        Cache::forever(self::GENERATION_KEY, self::generation() + 1);
    }

    /** @return Collection<int, Site> */
    private static function lookup(string $host): Collection
    {
        $candidates = self::candidates($host);
        $sites = Site::query()->whereIn('domain', $candidates)->get()->keyBy('domain');

        return collect($candidates)
            ->map(fn (string $domain) => $sites->get($domain))
            ->filter(fn (?Site $site) => $site?->coversHost($host))
            ->values();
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
