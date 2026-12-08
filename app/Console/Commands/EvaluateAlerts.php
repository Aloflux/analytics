<?php

namespace App\Console\Commands;

use App\Services\Monitoring\AlertEvaluator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class EvaluateAlerts extends Command
{
    protected $signature = 'monitor:alerts';

    protected $description = 'Evaluate alert rules and notify site owners when an alert fires or resolves';

    public function handle(AlertEvaluator $evaluator): int
    {
        $count = $evaluator->evaluateAll();

        // Heartbeat shown on the System page: proves the scheduler is running.
        Cache::forever('monitor:scheduler-heartbeat', now()->toIso8601String());

        $this->components->info("Evaluated {$count} alert ".str('rule')->plural($count).'.');

        return self::SUCCESS;
    }
}
