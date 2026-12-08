<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\ErrorEvent;
use App\Models\Event;
use App\Models\Site;
use App\Models\SystemException;
use App\Models\User;
use App\Services\Monitoring\SystemHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

/**
 * The super admin's home: accounts, platform-wide totals and health.
 * Everything here is aggregated; no individual site is shown.
 */
class HomeController extends Controller
{
    public function __invoke(SystemHealth $health): View
    {
        $since = today()->subDays(29);

        $signups = User::query()
            ->where('created_at', '>=', $since)
            ->get(['created_at'])
            ->countBy(fn (User $u) => $u->created_at->toDateString());

        $labels = [];
        for ($day = $since->copy(); $day->lte(today()); $day->addDay()) {
            $labels[] = $day->toDateString();
        }

        $checks = $health->checks();

        return view('admin.home', [
            'users' => [
                'total' => User::count(),
                'new_7d' => User::where('created_at', '>=', today()->subDays(6))->count(),
                'new_30d' => User::where('created_at', '>=', $since)->count(),
                'active_30d' => User::where('last_login_at', '>=', now()->subDays(30))->count(),
                'suspended' => User::whereNotNull('suspended_at')->count(),
                'unverified' => User::whereNull('email_verified_at')->count(),
            ],
            'platform' => [
                'sites' => Site::count(),
                'sites_down' => Site::where('uptime_enabled', true)->where('uptime_status', Site::DOWN)->count(),
                'pageviews_today' => Event::where('occurred_at', '>=', today())->count(),
                'errors_today' => ErrorEvent::where('occurred_at', '>=', today())->count(),
                'database_bytes' => $this->databaseSize(),
            ],
            'signupLabels' => $labels,
            'signupSeries' => array_map(fn ($d) => $signups[$d] ?? 0, $labels),
            'checks' => $checks,
            'overall' => collect($checks)->contains('status', 'fail') ? 'fail' : (collect($checks)->contains('status', 'warn') ? 'warn' : 'ok'),
            'exceptions' => SystemException::where('status', 'unresolved')->latest('last_seen_at')->limit(5)->get(),
            'unresolvedExceptions' => SystemException::where('status', 'unresolved')->count(),
            'recentUsers' => User::latest()->limit(5)->get(),
            'activity' => AdminActivity::with('actor:id,name')->latest('created_at')->limit(8)->get(),
        ]);
    }

    /** Size of the application database in bytes, when the driver can tell us. */
    private function databaseSize(): ?int
    {
        try {
            return match (DB::getDriverName()) {
                'sqlite' => is_file($path = DB::connection()->getDatabaseName()) ? filesize($path) : null,
                'mysql', 'mariadb' => (int) DB::selectOne('select sum(data_length + index_length) as size from information_schema.tables where table_schema = database()')->size,
                'pgsql' => (int) DB::selectOne('select pg_database_size(current_database()) as size')->size,
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }
}
