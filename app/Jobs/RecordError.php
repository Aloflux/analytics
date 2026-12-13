<?php

namespace App\Jobs;

use App\Models\ErrorGroup;
use App\Models\Site;
use App\Services\Analytics\VisitorIdentity;
use App\Services\Monitoring\IssueRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Jaybizzle\CrawlerDetect\CrawlerDetect;
use Jenssegers\Agent\Agent;

/**
 * Stores one JavaScript error occurrence from tracker.js (see
 * IssueRecorder for grouping, regressions and channel posts).
 */
class RecordError implements ShouldQueue
{
    use Queueable;

    /** @param  array{type: string, message: string, source: ?string, line: ?int, column: ?int, stack: ?string, handled: bool, release?: ?string, breadcrumbs?: ?array}  $error */
    public function __construct(
        private readonly int $siteId,
        private readonly string $ip,
        private readonly string $userAgent,
        private readonly string $pathname,
        private readonly ?string $hostname,
        private readonly array $error,
        private readonly CarbonImmutable $occurredAt,
    ) {
        $this->onQueue(config('analytics.queue'));
    }

    public function handle(IssueRecorder $recorder): void
    {
        if ((new CrawlerDetect)->isCrawler($this->userAgent)) {
            return;
        }

        $site = Site::find($this->siteId);

        if (! $site || ! $site->error_tracking_enabled) {
            return;
        }

        if (! $recorder->allow($site)) {
            return;
        }

        $identity = new VisitorIdentity($site, $this->ip, $this->userAgent);
        [$sessionId] = $identity->resolveSession();

        $agent = new Agent;
        $agent->setUserAgent($this->userAgent);

        $recorder->record($site, ErrorGroup::BROWSER, $this->error, [
            'hostname' => $this->hostname ?: $site->domain,
            'pathname' => VisitorIdentity::normalizePathname($this->pathname),
            'stack' => $this->error['stack'],
            'line' => $this->error['line'],
            'column' => $this->error['column'],
            'handled' => $this->error['handled'],
            'browser' => $agent->browser() ?: 'Other',
            'os' => $agent->platform() ?: 'Other',
            'device_type' => match (true) {
                $agent->isTablet() => 'tablet',
                $agent->isMobile() => 'mobile',
                default => 'desktop',
            },
            'visitor_hash' => $identity->hash(),
            'session_id' => $sessionId,
            'breadcrumbs' => $this->error['breadcrumbs'] ?? null,
        ], $this->occurredAt);
    }
}
