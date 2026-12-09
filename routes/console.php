<?php

use App\Models\CustomEvent;
use App\Models\ErrorEvent;
use App\Models\Event;
use App\Models\UptimeCheck;
use App\Models\WebVital;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Fold any unaggregated past days into daily_stats / stat_breakdowns.
// Raw events are only pruned when raw_event_retention_days is > 0.
Schedule::command('analytics:aggregate')->dailyAt('00:10');

Schedule::call(function () {
    $days = (int) config('analytics.raw_event_retention_days');

    if ($days <= 0) {
        return;
    }

    Event::query()
        ->where('occurred_at', '<', now()->subDays($days))
        ->chunkById(1000, fn ($events) => Event::destroy($events->pluck('id')))
    ;

    CustomEvent::query()->where('occurred_at', '<', now()->subDays($days))->delete();
})->dailyAt('01:00')->name('analytics:prune-events');

// Uptime: every minute, check the sites whose interval has elapsed.
Schedule::command('monitor:uptime')->everyMinute()->withoutOverlapping(10);
Schedule::command('monitor:alerts')->everyMinute()->withoutOverlapping(10);

Schedule::call(function () {
    if (($days = (int) config('analytics.uptime.retention_days')) > 0) {
        UptimeCheck::query()->where('checked_at', '<', now()->subDays($days))->delete();
    }

    if (($days = (int) config('analytics.errors.retention_days')) > 0) {
        ErrorEvent::query()->where('occurred_at', '<', now()->subDays($days))->delete();
    }

    if (($days = (int) config('analytics.vitals.retention_days')) > 0) {
        WebVital::query()->where('occurred_at', '<', now()->subDays($days))->delete();
    }
})->dailyAt('01:30')->name('monitor:prune');
