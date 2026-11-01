<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CollectDurationRequest;
use App\Http\Requests\CollectHitRequest;
use App\Jobs\RecordHit;
use App\Jobs\UpdateHitDuration;
use App\Models\Site;
use App\Services\Analytics\CollectSiteCache;
use App\Services\Analytics\CountryCode;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Public, unauthenticated ingestion endpoint hit by the tracking snippet on
 * every tracked site. Site lookup stays on the request; enrichment runs
 * with dispatchSync so a hit is written before 204 is returned. That way
 * production records visits without a queue worker, even if
 * QUEUE_CONNECTION is still database.
 */
class CollectController extends Controller
{
    public function store(CollectHitRequest $request): Response
    {
        $site = $this->resolveSite($request->string('domain')->toString());

        if (! $site) {
            return response()->noContent();
        }

        // The page's real host (sent by the tracker) when it belongs to this
        // site; otherwise fall back to the site's own domain.
        $hostname = Site::normalizeDomain($request->input('hostname') ?: $request->input('domain'));
        $hostname = $site->coversHost($hostname) ? $hostname : $site->domain;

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
            occurredAt: CarbonImmutable::now(),
            countryCode: $this->requestCountry($request),
            hostname: $hostname,
        );

        return response()->noContent();
    }

    public function duration(CollectDurationRequest $request): Response
    {
        $site = $this->resolveSite($request->string('domain')->toString());

        if ($site) {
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

    private function resolveSite(string $domain): ?Site
    {
        return CollectSiteCache::resolve($domain);
    }

    /**
     * Referrer host, or null when the visitor came from inside the site
     * (including sibling subdomains when the site covers subdomains).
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
