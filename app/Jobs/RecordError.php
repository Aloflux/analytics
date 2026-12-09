<?php

namespace App\Jobs;

use App\Models\ErrorEvent;
use App\Models\ErrorGroup;
use App\Models\Site;
use App\Services\Analytics\VisitorIdentity;
use App\Services\Monitoring\ChannelNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Jaybizzle\CrawlerDetect\CrawlerDetect;
use Jenssegers\Agent\Agent;

/**
 * Stores one JavaScript error occurrence and folds it into its issue.
 * A resolved issue that happens again is reopened (a regression) and the
 * release it came back in is noted; an ignored one keeps counting but
 * stays ignored. New issues and regressions are posted to the site's
 * Slack / Discord / webhook channels.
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

    public function handle(ChannelNotifier $channels): void
    {
        if ((new CrawlerDetect)->isCrawler($this->userAgent)) {
            return;
        }

        $site = Site::find($this->siteId);

        if (! $site || ! $site->error_tracking_enabled) {
            return;
        }

        $limit = (int) config('analytics.errors.max_per_site_per_minute');

        if ($limit > 0 && ! RateLimiter::attempt("analytics:errors:{$site->id}", $limit, fn () => true, 60)) {
            return;
        }

        $identity = new VisitorIdentity($site, $this->ip, $this->userAgent);
        [$sessionId] = $identity->resolveSession();

        $agent = new Agent;
        $agent->setUserAgent($this->userAgent);

        $error = $this->error;
        $fingerprint = ErrorGroup::fingerprint($error['type'], $error['message'], $error['source']);

        $release = $error['release'] ?? null;

        [$group, $outcome] = DB::transaction(function () use ($site, $error, $release, $fingerprint, $identity, $sessionId, $agent) {
            $group = ErrorGroup::createOrFirst(
                ['site_id' => $site->id, 'fingerprint' => $fingerprint],
                [
                    'type' => $error['type'],
                    'message' => $error['message'],
                    'source' => $error['source'],
                    'status' => ErrorGroup::UNRESOLVED,
                    'first_seen_at' => $this->occurredAt,
                    'last_seen_at' => $this->occurredAt,
                    'first_release' => $release,
                ],
            );

            $outcome = $group->wasRecentlyCreated ? 'new' : null;
            $updates = ['last_seen_at' => $this->occurredAt, 'occurrences' => DB::raw('occurrences + 1')];

            if ($release !== null) {
                $updates['last_release'] = $release;
            }

            if ($group->status === ErrorGroup::RESOLVED) {
                $updates += [
                    'status' => ErrorGroup::UNRESOLVED,
                    'resolved_at' => null,
                    'regressed_release' => $release,
                    'regressed_at' => $this->occurredAt,
                ];
                $outcome = 'regressed';
            }

            ErrorGroup::whereKey($group->id)->update($updates);

            ErrorEvent::create([
                'error_group_id' => $group->id,
                'site_id' => $site->id,
                'hostname' => $this->hostname ?: $site->domain,
                'pathname' => VisitorIdentity::normalizePathname($this->pathname),
                'stack' => $error['stack'],
                'line' => $error['line'],
                'column' => $error['column'],
                'handled' => $error['handled'],
                'browser' => $agent->browser() ?: 'Other',
                'os' => $agent->platform() ?: 'Other',
                'device_type' => match (true) {
                    $agent->isTablet() => 'tablet',
                    $agent->isMobile() => 'mobile',
                    default => 'desktop',
                },
                'visitor_hash' => $identity->hash(),
                'session_id' => $sessionId,
                'occurred_at' => $this->occurredAt,
                'release' => $release,
                'breadcrumbs' => $error['breadcrumbs'] ?? null,
            ]);

            return [$group, $outcome];
        });

        if ($outcome !== null) {
            $group->refresh();
            $channels->send($site, $outcome === 'new' ? 'issue.new' : 'issue.regressed', [
                'title' => ($outcome === 'new' ? 'New issue: ' : 'Regression: ').$group->type,
                'text' => $group->message,
                'url' => route('sites.errors.show', [$site, $group]),
                'tone' => $outcome === 'new' ? 'warning' : 'danger',
                'fields' => array_filter([
                    'Site' => $site->domain,
                    'Page' => VisitorIdentity::normalizePathname($this->pathname),
                    'Release' => $release,
                ]),
                'data' => [
                    'issue_id' => $group->id,
                    'type' => $group->type,
                    'message' => $group->message,
                    'release' => $release,
                ],
            ]);
        }
    }
}
