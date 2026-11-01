<?php

namespace App\Jobs;

use App\Models\CustomEvent;
use App\Models\Site;
use App\Services\Analytics\VisitorIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Jaybizzle\CrawlerDetect\CrawlerDetect;

/**
 * Stores one custom event (analytics.track / data-analytics-event) using
 * the same anonymous, daily-rotating visitor hash and session as pageviews,
 * so goal conversions can be counted per visitor.
 */
class RecordCustomEvent implements ShouldQueue
{
    use Queueable;

    /** @param  array<string, string>|null  $props */
    public function __construct(
        private readonly int $siteId,
        private readonly string $ip,
        private readonly string $userAgent,
        private readonly string $name,
        private readonly string $pathname,
        private readonly ?array $props,
        private readonly ?string $hostname,
        private readonly CarbonImmutable $occurredAt,
    ) {
        $this->onQueue(config('analytics.queue'));
    }

    public function handle(): void
    {
        if ((new CrawlerDetect)->isCrawler($this->userAgent)) {
            return;
        }

        $site = Site::find($this->siteId);

        if (! $site) {
            return;
        }

        $identity = new VisitorIdentity($site, $this->ip, $this->userAgent);
        [$sessionId] = $identity->resolveSession();

        CustomEvent::create([
            'site_id' => $site->id,
            'hostname' => $this->hostname ?: $site->domain,
            'name' => $this->name,
            'pathname' => VisitorIdentity::normalizePathname($this->pathname),
            'props' => $this->props,
            'visitor_hash' => $identity->hash(),
            'session_id' => $sessionId,
            'occurred_at' => $this->occurredAt,
        ]);
    }
}
