<?php

namespace App\Services\Monitoring;

use App\Models\Site;
use App\Models\UptimeCheck;
use App\Models\UptimeIncident;
use App\Notifications\SiteDown;
use App\Notifications\SiteRecovered;
use Carbon\CarbonInterval;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * Requests each site's homepage (or custom URL), records the result, and
 * opens or closes downtime incidents, alerting the owner, editors and the
 * site's notification channels on each change.
 *
 * A site is "up" when it answers with a status below 400 within the
 * timeout. A failure is retried once before the site is marked down, so a
 * single dropped packet doesn't page anyone.
 */
class UptimeMonitor
{
    private const CONCURRENCY = 20;

    /**
     * Sites with monitoring on whose last check is older than the interval.
     *
     * @return Collection<int, Site>
     */
    public function dueSites(): Collection
    {
        $cutoff = Carbon::now()->subMinutes((int) config('analytics.uptime.interval_minutes'))->addSeconds(30);

        return Site::query()
            ->where('uptime_enabled', true)
            ->where(fn ($query) => $query->whereNull('uptime_checked_at')->orWhere('uptime_checked_at', '<=', $cutoff))
            ->get();
    }

    /**
     * @param  Collection<int, Site>  $sites
     * @return Collection<int, UptimeCheck>
     */
    public function checkMany(Collection $sites): Collection
    {
        $results = collect();

        foreach ($sites->chunk(self::CONCURRENCY) as $chunk) {
            $outcomes = $this->probeMany($chunk);

            $failed = $chunk->filter(fn (Site $site) => ! $outcomes[$site->id]['is_up']);

            if ($failed->isNotEmpty()) {
                $delay = (int) config('analytics.uptime.retry_delay_ms');
                if ($delay > 0) {
                    usleep($delay * 1000);
                }

                foreach ($this->probeMany($failed) as $siteId => $outcome) {
                    $outcomes[$siteId] = $outcome;
                }
            }

            foreach ($chunk as $site) {
                $results->push($this->record($site, $outcomes[$site->id]));
            }
        }

        return $results;
    }

    public function check(Site $site): UptimeCheck
    {
        return $this->checkMany(collect([$site]))->first();
    }

    /**
     * @param  Collection<int, Site>  $sites
     * @return array<int, array{is_up: bool, status_code: ?int, response_ms: ?int, error: ?string}>
     */
    private function probeMany(Collection $sites): array
    {
        $outcomes = [];
        $requests = [];

        foreach ($sites as $site) {
            $url = $site->uptimeTarget();
            $blocked = $this->blockedReason($url);

            if ($blocked !== null) {
                $outcomes[$site->id] = ['is_up' => false, 'status_code' => null, 'response_ms' => null, 'error' => $blocked];
            } else {
                $requests[$site->id] = $url;
            }
        }

        if ($requests === []) {
            return $outcomes;
        }

        $started = [];
        $responses = Http::pool(function (Pool $pool) use ($requests, &$started) {
            foreach ($requests as $siteId => $url) {
                $started[$siteId] = hrtime(true);
                $pool->as((string) $siteId)
                    ->withHeaders(['User-Agent' => 'AnalyticsUptimeMonitor/1.0 (+uptime check)'])
                    ->timeout((int) config('analytics.uptime.timeout_seconds'))
                    ->connectTimeout(min(5, (int) config('analytics.uptime.timeout_seconds')))
                    ->withOptions(['allow_redirects' => [
                        'max' => 5,
                        'protocols' => ['http', 'https'],
                        'on_redirect' => function (RequestInterface $request, ResponseInterface $response, $uri) {
                            if (($reason = $this->blockedReason((string) $uri)) !== null) {
                                throw new RuntimeException('Redirect refused: '.$reason);
                            }
                        },
                    ]])
                    ->get($url);
            }
        });

        foreach ($requests as $siteId => $url) {
            $response = $responses[(string) $siteId] ?? null;
            $elapsed = (int) round((hrtime(true) - $started[$siteId]) / 1e6);

            if ($response instanceof Response) {
                $outcomes[$siteId] = [
                    'is_up' => $response->status() < 400,
                    'status_code' => $response->status(),
                    'response_ms' => $this->responseTime($response) ?? $elapsed,
                    'error' => $response->status() >= 400 ? 'HTTP '.$response->status().' '.$response->reason() : null,
                ];
            } else {
                $outcomes[$siteId] = [
                    'is_up' => false,
                    'status_code' => null,
                    'response_ms' => null,
                    'error' => $this->describe($response),
                ];
            }
        }

        return $outcomes;
    }

    /**
     * @param  array{is_up: bool, status_code: ?int, response_ms: ?int, error: ?string}  $outcome
     */
    private function record(Site $site, array $outcome): UptimeCheck
    {
        $now = Carbon::now();
        $previous = $site->uptime_status;
        $current = $outcome['is_up'] ? Site::UP : Site::DOWN;

        [$check, $incident] = DB::transaction(function () use ($site, $outcome, $now, $previous, $current) {
            $check = $site->uptimeChecks()->create($outcome + ['checked_at' => $now]);
            $incident = null;

            if ($current === Site::DOWN && $previous !== Site::DOWN) {
                $incident = $site->uptimeIncidents()->create([
                    'cause' => mb_substr($outcome['error'] ?? 'Unreachable', 0, 500),
                    'status_code' => $outcome['status_code'],
                    'started_at' => $now,
                ]);
            }

            if ($current === Site::UP && $previous === Site::DOWN) {
                $incident = $site->uptimeIncidents()->whereNull('resolved_at')->latest('started_at')->first();
                $incident?->update(['resolved_at' => $now]);
            }

            $site->forceFill([
                'uptime_status' => $current,
                'uptime_checked_at' => $now,
                'uptime_status_changed_at' => $previous !== $current ? $now : $site->uptime_status_changed_at,
            ])->saveQuietly();

            return [$check, $incident];
        });

        if ($incident) {
            $this->announce($site, $incident, $current === Site::DOWN);
        }

        return $check;
    }

    /**
     * Emails the owner and editors (when downtime emails are on) and posts
     * to the site's channels that subscribe to uptime events.
     */
    private function announce(Site $site, UptimeIncident $incident, bool $down): void
    {
        if ($site->uptime_alerts_enabled) {
            Notification::send($site->alertRecipients(), $down ? new SiteDown($site, $incident) : new SiteRecovered($site, $incident));
        }

        app(ChannelNotifier::class)->send($site, $down ? 'uptime.down' : 'uptime.up', [
            'title' => $down ? "{$site->domain} is down" : "{$site->domain} is back up",
            'text' => $down
                ? "Couldn’t reach {$site->uptimeTarget()}: {$incident->cause}"
                : "{$site->uptimeTarget()} is responding again after ".CarbonInterval::seconds($incident->durationSeconds())->cascade()->forHumans(['short' => true, 'parts' => 2]).' of downtime.',
            'url' => route('sites.uptime', $site),
            'tone' => $down ? 'danger' : 'success',
            'fields' => array_filter(['URL' => $site->uptimeTarget(), 'Status code' => $incident->status_code ? (string) $incident->status_code : null]),
            'data' => [
                'incident_id' => $incident->id,
                'cause' => $incident->cause,
                'started_at' => $incident->started_at?->toIso8601String(),
                'resolved_at' => $incident->resolved_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Why a URL must not be requested, or null when it's fine. Site domains
     * are user supplied, so the checker refuses anything that resolves to a
     * private, loopback, link-local or reserved address.
     */
    public function blockedReason(string $url): ?string
    {
        try {
            $uri = new Uri($url);
        } catch (Throwable) {
            return 'Invalid URL';
        }

        if (! in_array($uri->getScheme(), ['http', 'https'], true) || $uri->getHost() === '') {
            return 'Only http and https URLs can be monitored';
        }

        if (config('analytics.uptime.allow_private_hosts')) {
            return null;
        }

        $host = trim($uri->getHost(), '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);

        if ($ips === []) {
            return 'DNS lookup failed for '.$host;
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $host.' resolves to a private or reserved address';
            }
        }

        return null;
    }

    /** @return list<string> */
    protected function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn ($r) => $r['ip'] ?? $r['ipv6'] ?? null, $records)));
    }

    private function responseTime(Response $response): ?int
    {
        $seconds = $response->handlerStats()['total_time'] ?? null;

        return is_numeric($seconds) && $seconds > 0 ? (int) round($seconds * 1000) : null;
    }

    private function describe(mixed $failure): string
    {
        if (! $failure instanceof Throwable) {
            return 'No response';
        }

        $message = $failure->getMessage();

        return match (true) {
            str_contains($message, 'Redirect refused') => mb_substr(substr($message, strpos($message, 'Redirect refused')), 0, 200),
            str_contains($message, 'timed out'), str_contains($message, 'cURL error 28') => 'Timed out',
            str_contains($message, 'Could not resolve'), str_contains($message, 'cURL error 6') => 'DNS lookup failed',
            str_contains($message, 'SSL'), str_contains($message, 'certificate'), str_contains($message, 'cURL error 60') => 'TLS/SSL error',
            str_contains($message, 'Connection refused'), str_contains($message, 'cURL error 7') => 'Connection refused',
            default => mb_substr($message, 0, 200),
        };
    }
}
