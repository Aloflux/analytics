<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CollectServerErrorRequest;
use App\Models\ErrorGroup;
use App\Models\Site;
use App\Services\Analytics\CollectSiteCache;
use App\Services\Analytics\VisitorIdentity;
use App\Services\Monitoring\IssueRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Jenssegers\Agent\Agent;

/**
 * Receives exceptions from a monitored site's backend, so a 500 shows up
 * with its real exception, file, line and stack trace instead of only
 * "HTTP 500".
 *
 * No setup is needed: like tracker.js, a report is filed under the site
 * whose domain it names ("domain", or the host of "url"), including
 * parent sites that roll up subdomains. A site can opt in to a server key
 * (Settings → Server errors); from then on only reports carrying it as
 * "Authorization: Bearer srv_…" are accepted for that site.
 */
class ServerErrorController extends Controller
{
    public function store(CollectServerErrorRequest $request, IssueRecorder $recorder): Response|JsonResponse
    {
        $where = $request->requestDetails();
        $key = $request->bearerToken() ?? $request->header('X-Analytics-Key');

        if ($key) {
            $site = Site::findByServerKey($key);

            if (! $site) {
                return response()->json(['message' => 'Invalid server key.'], 401);
            }

            $sites = collect([$site]);
        } else {
            $host = Site::normalizeDomain((string) ($request->input('domain') ?: $where['hostname']));
            // Sites that locked server errors to a key don't take keyless reports.
            $sites = $host === '' ? collect() : CollectSiteCache::targets($host)
                ->map(fn (Site $site) => $site->fresh())
                ->filter(fn (?Site $site) => $site && $site->server_key === null)
                ->values();

            if ($sites->isEmpty()) {
                return response()->json(['message' => 'No site accepts server errors for this domain.'], 404);
            }
        }

        $error = $request->errorDetails();
        $issues = [];

        foreach ($sites as $site) {
            if ($site->error_tracking_enabled && $recorder->allow($site)) {
                $issues[] = $this->record($recorder, $request, $site, $error, $where)->id;
            }
        }

        return $issues === [] ? response()->noContent() : response()->json(['issue_id' => $issues[0], 'issue_ids' => $issues], 202);
    }

    /**
     * @param  array{type: string, message: string, source: ?string, line: ?int, stack: ?string, release: ?string}  $error
     * @param  array{hostname: ?string, pathname: string, method: ?string}  $where
     */
    private function record(IssueRecorder $recorder, CollectServerErrorRequest $request, Site $site, array $error, array $where): ErrorGroup
    {
        $ip = (string) ($request->input('ip') ?: '');
        $userAgent = (string) $request->input('user_agent', '');

        $event = [
            'hostname' => $where['hostname'] ?: $site->domain,
            'pathname' => VisitorIdentity::normalizePathname($where['pathname']),
            'stack' => $error['stack'],
            'line' => $error['line'],
            'column' => null,
            'handled' => false,
            'request_method' => $where['method'],
            'environment' => $request->environment(),
            // Without the visitor's IP every event counts as one "user".
            'visitor_hash' => $ip !== ''
                ? (new VisitorIdentity($site, $ip, $userAgent))->hash()
                : hash('sha256', 'server|'.$site->id),
            'session_id' => null,
        ];

        if ($userAgent !== '') {
            $agent = new Agent;
            $agent->setUserAgent($userAgent);
            $event += [
                'browser' => $agent->browser() ?: 'Other',
                'os' => $agent->platform() ?: 'Other',
                'device_type' => $agent->isTablet() ? 'tablet' : ($agent->isMobile() ? 'mobile' : 'desktop'),
            ];
        }

        return $recorder->record($site, ErrorGroup::SERVER, $error, $event, CarbonImmutable::now());
    }
}
