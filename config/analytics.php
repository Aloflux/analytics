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

    /*
     * JavaScript error tracking (sent by tracker.js to /api/collect/error).
     * Occurrences older than the retention window are pruned nightly; the
     * grouped issues themselves are kept. 0 keeps occurrences forever.
     * The per-minute cap stops one broken deploy flooding the database.
     */
    'errors' => [
        'retention_days' => (int) env('ANALYTICS_ERROR_RETENTION_DAYS', 90),
        'max_per_site_per_minute' => (int) env('ANALYTICS_ERRORS_PER_MINUTE', 600),
    ],

    /*
     * Web Vitals (page speed) samples sent by tracker.js to
     * /api/collect/vitals. Pruned nightly after retention_days; 0 keeps
     * them forever.
     */
    'vitals' => [
        'retention_days' => (int) env('ANALYTICS_VITALS_RETENTION_DAYS', 90),
    ],

    /*
     * Record this application's own exceptions in `system_exceptions`
     * (shown to super admins on the System page).
     */
    'system_exceptions' => (bool) env('ANALYTICS_RECORD_EXCEPTIONS', true),

    /*
     * Bearer token for the Prometheus-format /metrics endpoint. Leave
     * empty to disable the endpoint (it then returns 404).
     */
    'metrics_token' => env('ANALYTICS_METRICS_TOKEN'),

    /*
     * Uptime monitoring. `monitor:uptime` runs every minute from the
     * scheduler and checks each site whose last check is older than
     * interval_minutes. A failed check is retried once after
     * retry_delay_ms before the site is marked down.
     *
     * allow_private_hosts lets checks reach localhost / private networks.
     * Leave it false in production: site domains are user supplied, so
     * this guards against the checker being used to probe internal hosts.
     */
    'uptime' => [
        'interval_minutes' => max(1, (int) env('ANALYTICS_UPTIME_INTERVAL', 5)),
        'timeout_seconds' => (int) env('ANALYTICS_UPTIME_TIMEOUT', 10),
        'retry_delay_ms' => (int) env('ANALYTICS_UPTIME_RETRY_DELAY_MS', 1500),
        'slow_threshold_ms' => (int) env('ANALYTICS_UPTIME_SLOW_MS', 2000),
        'retention_days' => (int) env('ANALYTICS_UPTIME_RETENTION_DAYS', 90),
        'allow_private_hosts' => (bool) env('ANALYTICS_UPTIME_ALLOW_PRIVATE', false),
    ],
];
