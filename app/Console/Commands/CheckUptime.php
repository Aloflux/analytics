<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Services\Monitoring\UptimeMonitor;
use Illuminate\Console\Command;

class CheckUptime extends Command
{
    protected $signature = 'monitor:uptime {--site= : Check only this site id, even if it is not due}';

    protected $description = 'Check whether monitored sites are up, recording downtime incidents and sending alerts';

    public function handle(UptimeMonitor $monitor): int
    {
        $sites = $this->option('site')
            ? Site::whereKey($this->option('site'))->get()
            : $monitor->dueSites();

        if ($sites->isEmpty()) {
            $this->components->info('No sites due for an uptime check.');

            return self::SUCCESS;
        }

        foreach ($monitor->checkMany($sites) as $check) {
            $site = $sites->firstWhere('id', $check->site_id);
            $this->components->twoColumnDetail(
                $site->domain,
                $check->is_up
                    ? "<fg=green>up</> {$check->status_code} · {$check->response_ms}ms"
                    : "<fg=red>down</> {$check->error}",
            );
        }

        return self::SUCCESS;
    }
}
