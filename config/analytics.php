<?php

return [
    /*
     * How long a period of inactivity (minutes) before a visitor's next hit
     * starts a new session rather than continuing the current one.
     */
    'session_timeout_minutes' => 30,

    /*
     * Same IP + browser hitting the same pathname again inside this
     * window is ignored. Stops refresh loops from inflating pageviews.
     * A different browser on that IP still records. Set to 0 to disable.
     */
    'pageview_dedupe_seconds' => (int) env('ANALYTICS_PAGEVIEW_DEDUPE_SECONDS', 30),

    /*
     * How long to keep raw per-hit rows in `events` (and raw custom
     * events). Daily totals in daily_stats / stat_breakdowns are kept
     * forever. Set to 0 to keep raw rows forever as well (traffic
     * filters, goals, exports, and click-level history stay available
     * for any date range).
     */
    'raw_event_retention_days' => (int) env('ANALYTICS_RAW_EVENT_RETENTION_DAYS', 0),

    /*
     * Hits are attributed to the host in the browser's Origin header.
     * When true, requests without an Origin header (curl, server-side
     * scripts) are dropped instead of trusting the host in the payload.
     */
    'strict_origin' => (bool) env('ANALYTICS_STRICT_ORIGIN', false),

    /*
     * Queue name used only if ingest is ever switched back to a
     * queued dispatch. CollectController uses dispatchSync, so this
     * is unused on the live collect path.
     */
    'queue' => env('ANALYTICS_QUEUE', 'analytics'),

    /*
     * GeoIP driver. 'http' looks up public IPs via geojs.io (cached).
     * Cloudflare CF-IPCountry is applied first when the header is present.
     * Set to 'null' to skip lookups.
     */
    'geoip_driver' => env('ANALYTICS_GEOIP_DRIVER', 'http'),

    'geoip_cache_days' => (int) env('ANALYTICS_GEOIP_CACHE_DAYS', 30),
];
