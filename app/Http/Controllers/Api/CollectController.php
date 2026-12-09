<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CollectDurationRequest;
use App\Http\Requests\CollectErrorRequest;
use App\Http\Requests\CollectEventRequest;
use App\Http\Requests\CollectHitRequest;
use App\Http\Requests\CollectVitalsRequest;
use App\Jobs\RecordCustomEvent;
use App\Jobs\RecordError;
use App\Jobs\RecordHit;
use App\Jobs\RecordWebVitals;
use App\Jobs\UpdateHitDuration;
use App\Models\Site;
use App\Services\Analytics\CollectSiteCache;
use App\Services\Analytics\CountryCode;
use App\Services\Monitoring\Release;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * Public, unauthenticated ingestion endpoints hit by the tracking snippet on
 * every tracked site. Enrichment runs with dispatchSync so a hit is written
 * before 204 is returned. That way production records visits without a
 * queue worker, even if QUEUE_CONNECTION is still database.
 *
 * Which sites receive a hit is decided by the host the page was served
 * from — taken from the browser-set Origin header when present, so a page
 * on another domain that copies the snippet cannot inject traffic. See
 * CollectSiteCache for how one host can feed a subdomain site and its
 * opted-in parent at the same time.
 */
class CollectController extends Controller
{
    public function store(CollectHitRequest $request): Response
    {
        [$host, $sites] = $this->targets($request);
        $now = CarbonImmutable::now();

        foreach ($sites as $site) {
            RecordHit::dispatchSync(
                siteId: $site->id,
                ip: $request->ip(),
                userAgent: (string) $request->userAgent(),
                pathname: $request->string('pathname')->toString(),
                referrerDomain: $this->externalReferrerDomain($request->input('referrer'), $site),
                utmSource: $request->input('utm_source'),
                utmMedium: $request->input('utm_medium'),
                utmCampaign: $request->input('utm_campaign'),
                durationSeconds: null,
                occurredAt: $now,
                countryCode: $this->requestCountry($request),
                hostname: $host,
                release: Release::normalize($request->input('release')),
            );
        }

        return response()->noContent();
    }

    public function duration(CollectDurationRequest $request): Response
    {
        [, $sites] = $this->targets($request);

        foreach ($sites as $site) {
            UpdateHitDuration::dispatchSync(
                siteId: $site->id,
                ip: $request->ip(),
                userAgent: (string) $request->userAgent(),
                pathname: $request->string('pathname')->toString(),
                durationSeconds: $request->integer('duration'),
            );
        }

        return response()->noContent();
    }

    public function event(CollectEventRequest $request): Response
    {
        [$host, $sites] = $this->targets($request);
        $now = CarbonImmutable::now();

        foreach ($sites as $site) {
            RecordCustomEvent::dispatchSync(
                siteId: $site->id,
                ip: $request->ip(),
                userAgent: (string) $request->userAgent(),
                name: trim($request->string('name')->toString()),
                pathname: $request->string('pathname')->toString(),
                props: $request->props(),
                hostname: $host,
                occurredAt: $now,
            );
        }

        return response()->noContent();
    }

    public function error(CollectErrorRequest $request): Response
    {
        [$host, $sites] = $this->targets($request);
        $now = CarbonImmutable::now();
        $details = $request->errorDetails();

        foreach ($sites as $site) {
            RecordError::dispatchSync(
                siteId: $site->id,
                ip: $request->ip(),
                userAgent: (string) $request->userAgent(),
                pathname: $request->string('pathname')->toString(),
                hostname: $host,
                error: $details,
                occurredAt: $now,
            );
        }

        return response()->noContent();
    }

    public function vitals(CollectVitalsRequest $request): Response
    {
        [, $sites] = $this->targets($request);
        $metrics = $request->metrics();

        if ($metrics === []) {
            return response()->noContent();
        }

        foreach ($sites as $site) {
            RecordWebVitals::dispatchSync(
                siteId: $site->id,
                userAgent: (string) $request->userAgent(),
                pathname: $request->string('pathname')->toString(),
                metrics: $metrics,
                release: Release::normalize($request->input('release')),
                occurredAt: CarbonImmutable::now(),
            );
        }

        return response()->noContent();
    }

    /**
     * @return array{0: string, 1: Collection<int, Site>}
     */
    private function targets(Request $request): array
    {
        $host = $this->pageHost($request);

        return [$host ?? '', $host ? CollectSiteCache::targets($host) : collect()];
    }

    /**
     * The host the tracked page lives on, or null when the hit must be
     * dropped. Browsers always send Origin on these cross-site POSTs (fetch
     * and sendBeacon alike) and page scripts cannot change it, so it wins
     * over anything in the payload. Without Origin (server-side calls,
     * very old browsers) the payload is used unless strict mode is on.
     */
    private function pageHost(Request $request): ?string
    {
        $origin = $request->headers->get('Origin');

        if ($origin !== null && $origin !== '') {
            $host = parse_url($origin, PHP_URL_HOST);

            // "null" origins come from sandboxed iframes, file:// pages, etc.
            return is_string($host) && $host !== '' ? Site::normalizeDomain($host) : null;
        }

        if (config('analytics.strict_origin')) {
            return null;
        }

        $host = Site::normalizeDomain($request->input('hostname') ?: $request->input('domain'));

        return $host !== '' ? $host : null;
    }

    /**
     * Referrer host, or null when the visitor came from inside the site
     * (including opted-in subdomains).
     */
    private function externalReferrerDomain(?string $referrer, Site $site): ?string
    {
        if (! $referrer) {
            return null;
        }

        $host = Site::normalizeDomain(parse_url($referrer, PHP_URL_HOST) ?: '');

        if ($host === '' || $site->coversHost($host)) {
            return null;
        }

        return $host;
    }

    private function requestCountry(Request $request): ?string
    {
        return CountryCode::normalize($request->header('CF-IPCountry'));
    }
}
