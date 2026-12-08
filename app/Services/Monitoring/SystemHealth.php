<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Health checks for this application, shown on the System page.
 * Each check returns ['status' => ok|warn|fail, 'value' => string, 'detail' => string].
 */
class SystemHealth
{
    /** @return array<string, array{status: string, value: string, detail: string}> */
    public function checks(): array
    {
        return [
            'Database' => $this->database(),
            'Cache' => $this->cache(),
            'Scheduler' => $this->scheduler(),
            'Queue' => $this->queue(),
            'Failed jobs' => $this->failedJobs(),
            'Disk' => $this->disk(),
        ];
    }

    private function database(): array
    {
        try {
            $start = hrtime(true);
            DB::select('select 1');
            $ms = round((hrtime(true) - $start) / 1e6, 1);

            return ['status' => $ms > 250 ? 'warn' : 'ok', 'value' => $ms.' ms', 'detail' => DB::getDriverName().' · query round-trip'];
        } catch (Throwable $e) {
            return ['status' => 'fail', 'value' => 'Unreachable', 'detail' => Str::limit($e->getMessage(), 120)];
        }
    }

    private function cache(): array
    {
        try {
            $key = 'monitor:health:'.Str::random(8);
            Cache::put($key, 'ok', 10);
            $ok = Cache::pull($key) === 'ok';

            return ['status' => $ok ? 'ok' : 'fail', 'value' => $ok ? 'Read/write OK' : 'Read failed', 'detail' => 'store: '.config('cache.default')];
        } catch (Throwable $e) {
            return ['status' => 'fail', 'value' => 'Error', 'detail' => Str::limit($e->getMessage(), 120)];
        }
    }

    private function scheduler(): array
    {
        $beat = Cache::get('monitor:scheduler-heartbeat');

        if (! $beat) {
            return ['status' => 'warn', 'value' => 'Never ran', 'detail' => 'Add `php artisan schedule:run` to cron every minute'];
        }

        $last = Carbon::parse($beat);
        $stale = $last->lt(now()->subMinutes(3));

        return ['status' => $stale ? 'fail' : 'ok', 'value' => $last->diffForHumans(), 'detail' => $stale ? 'Uptime checks and alerts are not running' : 'Uptime checks and alerts running'];
    }

    private function queue(): array
    {
        if (config('queue.default') !== 'database' || ! Schema::hasTable('jobs')) {
            return ['status' => 'ok', 'value' => config('queue.default'), 'detail' => 'Ingest runs synchronously'];
        }

        $pending = DB::table('jobs')->count();
        $oldest = DB::table('jobs')->min('created_at');
        $age = $oldest ? now()->diffInMinutes(Carbon::createFromTimestamp($oldest)) : 0;

        return [
            'status' => $age > 15 ? 'warn' : 'ok',
            'value' => number_format($pending).' pending',
            'detail' => $oldest ? 'oldest waiting '.round($age).' min' : 'queue empty',
        ];
    }

    private function failedJobs(): array
    {
        if (! Schema::hasTable('failed_jobs')) {
            return ['status' => 'ok', 'value' => '0', 'detail' => 'no failed_jobs table'];
        }

        $total = DB::table('failed_jobs')->count();
        $recent = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

        return ['status' => $recent > 0 ? 'warn' : 'ok', 'value' => number_format($total), 'detail' => $recent.' in the last 24 hours'];
    }

    private function disk(): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        if (! $free || ! $total) {
            return ['status' => 'warn', 'value' => 'Unknown', 'detail' => 'could not read disk usage'];
        }

        $usedPct = round((1 - $free / $total) * 100);

        return [
            'status' => $usedPct >= 95 ? 'fail' : ($usedPct >= 85 ? 'warn' : 'ok'),
            'value' => $usedPct.'% used',
            'detail' => round($free / 1073741824, 1).' GB free',
        ];
    }
}
