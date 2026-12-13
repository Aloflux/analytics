<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CollectServerErrorRequest;
use App\Models\ErrorGroup;
use App\Models\Site;
use App\Services\Analytics\VisitorIdentity;
use App\Services\Monitoring\IssueRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Jenssegers\Agent\Agent;

/**
 * Receives exceptions from a monitored site's backend, so a 500 shows up
 * with its real exception, file, line and stack trace instead of only
 * "HTTP 500". Authenticated with the site's server key, sent as
 * "Authorization: Bearer srv_…" (Settings → Server errors).
 */
class ServerErrorController extends Controller
{
    public function store(CollectServerErrorRequest $request, IssueRecorder $recorder): Response|JsonResponse
    {
        $site = Site::findByServerKey($request->bearerToken() ?? $request->header('X-Analytics-Key'));

        if (! $site) {
            return response()->json(['message' => 'Invalid server key.'], 401);
        }

        if (! $site->error_tracking_enabled || ! $recorder->allow($site)) {
            return response()->noContent();
        }

        $error = $request->errorDetails();
        $where = $request->requestDetails();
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

        $group = $recorder->record($site, ErrorGroup::SERVER, $error, $event, CarbonImmutable::now());

        return response()->json(['issue_id' => $group->id], 202);
    }
}
