<?php

namespace App\Http\Controllers;

use App\Models\ErrorEvent;
use App\Models\Event;
use App\Models\SystemException;
use App\Services\Monitoring\SystemHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Super-admin view of the platform itself: health checks, ingestion
 * volume across all sites, and this app's own exceptions. Individual
 * sites are never listed; they belong to their owners.
 */
class SystemController extends Controller
{
    public function index(Request $request, SystemHealth $health): View
    {
        $status = $request->query('status') === 'resolved' ? 'resolved' : 'unresolved';

        $hourly = Event::query()
            ->where('occurred_at', '>=', now()->subHours(23)->startOfHour())
            ->get(['occurred_at'])
            ->countBy(fn ($e) => $e->occurred_at->format('Y-m-d H:00'));
        $hourlyErrors = ErrorEvent::query()
            ->where('occurred_at', '>=', now()->subHours(23)->startOfHour())
            ->get(['occurred_at'])
            ->countBy(fn ($e) => $e->occurred_at->format('Y-m-d H:00'));

        $labels = [];
        for ($t = now()->subHours(23)->startOfHour(); $t->lte(now()); $t->addHour()) {
            $labels[] = $t->format('Y-m-d H:00');
        }

        return view('system.index', [
            'checks' => $health->checks(),
            'status' => $status,
            'exceptions' => SystemException::query()->where('status', $status)->latest('last_seen_at')->limit(50)->get(),
            'exceptionCounts' => SystemException::query()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status'),
            'chartLabels' => array_map(fn ($l) => Carbon::parse($l)->format('H:00'), $labels),
            'trafficSeries' => array_map(fn ($l) => $hourly[$l] ?? 0, $labels),
            'errorSeries' => array_map(fn ($l) => $hourlyErrors[$l] ?? 0, $labels),
            'versions' => ['PHP' => PHP_VERSION, 'Laravel' => app()->version(), 'Environment' => app()->environment()],
        ]);
    }

    public function showException(SystemException $exception): View
    {
        return view('system.exception', ['exception' => $exception->load('lastUser')]);
    }

    public function updateException(Request $request, SystemException $exception): RedirectResponse
    {
        $exception->update($request->validate(['status' => ['required', Rule::in(['resolved', 'unresolved'])]]));

        return redirect()->route('system')->with('status', $exception->status === 'resolved' ? 'Exception resolved. It reopens if it happens again.' : 'Exception reopened.');
    }

    public function destroyResolved(): RedirectResponse
    {
        $deleted = SystemException::query()->where('status', 'resolved')->delete();

        return back()->with('status', "Cleared {$deleted} resolved ".str('exception')->plural($deleted).'.');
    }
}
