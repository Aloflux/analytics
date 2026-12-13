<?php

namespace App\Services\Monitoring;

use App\Models\ErrorEvent;
use App\Models\ErrorGroup;
use App\Models\Site;
use App\Services\Analytics\VisitorIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Stores one error occurrence (browser or server) and folds it into its
 * issue. A resolved issue that happens again is reopened (a regression)
 * and the release it came back in is noted; an ignored one keeps counting
 * but stays ignored. New issues and regressions are posted to the site's
 * Slack / Discord / webhook channels.
 */
class IssueRecorder
{
    public function __construct(private readonly ChannelNotifier $channels) {}

    /** False when the per-site error rate limit is used up for this minute. */
    public function allow(Site $site): bool
    {
        $limit = (int) config('analytics.errors.max_per_site_per_minute');

        return $limit <= 0 || RateLimiter::attempt("analytics:errors:{$site->id}", $limit, fn () => true, 60);
    }

    /**
     * @param  array{type: string, message: string, source: ?string, release?: ?string}  $error
     * @param  array<string, mixed>  $event  error_events columns besides the group, site, release and time
     */
    public function record(Site $site, string $origin, array $error, array $event, CarbonImmutable $occurredAt): ErrorGroup
    {
        $fingerprint = ErrorGroup::fingerprint($error['type'], $error['message'], $error['source'], $origin);
        $release = $error['release'] ?? null;

        [$group, $outcome] = DB::transaction(function () use ($site, $origin, $error, $event, $release, $fingerprint, $occurredAt) {
            $group = ErrorGroup::createOrFirst(
                ['site_id' => $site->id, 'fingerprint' => $fingerprint],
                [
                    'origin' => $origin,
                    'type' => $error['type'],
                    'message' => $error['message'],
                    'source' => $error['source'],
                    'status' => ErrorGroup::UNRESOLVED,
                    'first_seen_at' => $occurredAt,
                    'last_seen_at' => $occurredAt,
                    'first_release' => $release,
                ],
            );

            $outcome = $group->wasRecentlyCreated ? 'new' : null;
            $updates = ['last_seen_at' => $occurredAt, 'occurrences' => DB::raw('occurrences + 1')];

            if ($release !== null) {
                $updates['last_release'] = $release;
            }

            if ($group->status === ErrorGroup::RESOLVED) {
                $updates += [
                    'status' => ErrorGroup::UNRESOLVED,
                    'resolved_at' => null,
                    'regressed_release' => $release,
                    'regressed_at' => $occurredAt,
                ];
                $outcome = 'regressed';
            }

            ErrorGroup::whereKey($group->id)->update($updates);

            ErrorEvent::create($event + [
                'error_group_id' => $group->id,
                'site_id' => $site->id,
                'occurred_at' => $occurredAt,
                'release' => $release,
            ]);

            return [$group, $outcome];
        });

        if ($outcome !== null) {
            $group->refresh();
            $page = VisitorIdentity::normalizePathname((string) ($event['pathname'] ?? '/'));

            $this->channels->send($site, $outcome === 'new' ? 'issue.new' : 'issue.regressed', [
                'title' => ($outcome === 'new' ? 'New issue: ' : 'Regression: ').$group->type.($group->isServer() ? ' (server)' : ''),
                'text' => $group->message,
                'url' => route('sites.errors.show', [$site, $group]),
                'tone' => $outcome === 'new' ? 'warning' : 'danger',
                'fields' => array_filter([
                    'Site' => $site->domain,
                    'Page' => isset($event['request_method']) ? $event['request_method'].' '.$page : $page,
                    'Where' => $group->isServer() ? $group->source.(isset($event['line']) ? ':'.$event['line'] : '') : null,
                    'Release' => $release,
                ]),
                'data' => [
                    'issue_id' => $group->id,
                    'origin' => $group->origin,
                    'type' => $group->type,
                    'message' => $group->message,
                    'release' => $release,
                ],
            ]);
        }

        return $group;
    }
}
