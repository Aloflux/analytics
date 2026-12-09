<?php

namespace App\Jobs;

use App\Models\Site;
use App\Models\WebVital;
use App\Services\Analytics\VisitorIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Jaybizzle\CrawlerDetect\CrawlerDetect;
use Jenssegers\Agent\Agent;

/**
 * Stores the page speed measurements from one page load. Nothing that
 * identifies the visitor is kept, only the page, device type and release.
 */
class RecordWebVitals implements ShouldQueue
{
    use Queueable;

    /** @param  array<string, float>  $metrics */
    public function __construct(
        private readonly int $siteId,
        private readonly string $userAgent,
        private readonly string $pathname,
        private readonly array $metrics,
        private readonly ?string $release,
        private readonly CarbonImmutable $occurredAt,
    ) {
        $this->onQueue(config('analytics.queue'));
    }

    public function handle(): void
    {
        if ((new CrawlerDetect)->isCrawler($this->userAgent) || ! Site::whereKey($this->siteId)->exists()) {
            return;
        }

        $agent = new Agent;
        $agent->setUserAgent($this->userAgent);
        $device = match (true) {
            $agent->isTablet() => 'tablet',
            $agent->isMobile() => 'mobile',
            default => 'desktop',
        };
        $pathname = VisitorIdentity::normalizePathname($this->pathname);

        $rows = [];
        foreach ($this->metrics as $metric => $value) {
            $rows[] = [
                'site_id' => $this->siteId,
                'pathname' => $pathname,
                'metric' => $metric,
                'value' => $value,
                'rating' => WebVital::rate($metric, $value),
                'device_type' => $device,
                'release' => $this->release,
                'occurred_at' => $this->occurredAt,
            ];
        }

        WebVital::insert($rows);
    }
}
