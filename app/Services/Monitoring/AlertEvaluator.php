<?php

namespace App\Services\Monitoring;

use App\Models\AlertRule;
use App\Notifications\AlertStateChanged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Evaluates threshold alert rules, Grafana style: each rule reads one
 * metric over a trailing window and moves between ok / firing / no_data.
 * The site owner and editors are emailed, and the site's notification
 * channels posted to, when a rule starts firing and when it resolves.
 */
class AlertEvaluator
{
    public function __construct(private readonly ChannelNotifier $channels)
    {
    }

    public function evaluateAll(): int
    {
        $count = 0;

        AlertRule::query()->where('enabled', true)->with(['site.user', 'site.members.user'])->chunkById(200, function ($rules) use (&$count) {
            foreach ($rules as $rule) {
                $this->evaluate($rule);
                $count++;
            }
        });

        return $count;
    }

    public function evaluate(AlertRule $rule): void
    {
        $value = $this->measure($rule);
        $previous = $rule->state;
        $state = match (true) {
            $value === null => AlertRule::NO_DATA,
            $rule->breached($value) => AlertRule::FIRING,
            default => AlertRule::OK,
        };

        $rule->forceFill([
            'state' => $state,
            'last_value' => $value,
            'last_evaluated_at' => Carbon::now(),
            'last_triggered_at' => $state === AlertRule::FIRING && $previous !== AlertRule::FIRING ? Carbon::now() : $rule->last_triggered_at,
        ])->save();

        $changed = ($state === AlertRule::FIRING) !== ($previous === AlertRule::FIRING);

        if ($changed && $rule->site) {
            $firing = $state === AlertRule::FIRING;
            Notification::send($rule->site->alertRecipients(), new AlertStateChanged($rule, $firing));

            $this->channels->send($rule->site, $firing ? 'alert.firing' : 'alert.resolved', [
                'title' => ($firing ? 'Alert firing: ' : 'Alert resolved: ').$rule->name,
                'text' => 'Condition: '.$rule->condition(),
                'url' => route('sites.alerts', $rule->site),
                'tone' => $firing ? 'danger' : 'success',
                'fields' => ['Site' => $rule->site->domain, 'Current value' => $rule->format($rule->last_value)],
                'data' => ['rule_id' => $rule->id, 'metric' => $rule->metric, 'value' => $rule->last_value, 'threshold' => $rule->threshold],
            ]);
        }
    }

    /** The metric's current value over the rule's window, or null with no data. */
    public function measure(AlertRule $rule): ?float
    {
        $site = $rule->site;
        $since = Carbon::now()->subMinutes($rule->window_minutes);

        return match ($rule->metric) {
            'visitors' => (float) $site->events()->where('occurred_at', '>=', $since)->distinct()->count('visitor_hash'),
            'pageviews' => (float) $site->events()->where('occurred_at', '>=', $since)->count(),
            'errors' => (float) $site->errorEvents()->where('occurred_at', '>=', $since)->count(),
            'response_time' => ($avg = $site->uptimeChecks()->where('checked_at', '>=', $since)->where('is_up', true)->avg('response_ms')) === null
                ? null
                : round((float) $avg, 1),
            'failed_checks' => $site->uptimeChecks()->where('checked_at', '>=', $since)->exists()
                ? (float) $site->uptimeChecks()->where('checked_at', '>=', $since)->where('is_up', false)->count()
                : null,
            default => null,
        };
    }
}
