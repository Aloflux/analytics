<?php

namespace App\Http\Controllers;

use App\Models\AlertRule;
use App\Models\ErrorEvent;
use App\Models\Event;
use App\Models\Site;
use App\Models\SystemException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prometheus text exposition format, so the installation can be scraped
 * and graphed in Grafana. Requires `Authorization: Bearer <token>` where
 * the token is ANALYTICS_METRICS_TOKEN; returns 404 when no token is set.
 */
class MetricsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $token = (string) config('analytics.metrics_token');

        abort_if($token === '', 404);
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);

        $since = today();
        $sites = Site::query()->get(['id', 'domain', 'uptime_enabled', 'uptime_status']);
        $pageviews = Event::query()->where('occurred_at', '>=', $since)->select('site_id', DB::raw('count(*) as n'), DB::raw('count(distinct visitor_hash) as v'))->groupBy('site_id')->get()->keyBy('site_id');
        $errors = ErrorEvent::query()->where('occurred_at', '>=', $since)->select('site_id', DB::raw('count(*) as n'))->groupBy('site_id')->pluck('n', 'site_id');
        $response = DB::table('uptime_checks')->where('checked_at', '>=', now()->subHour())->where('is_up', true)
            ->select('site_id', DB::raw('avg(response_ms) as ms'))->groupBy('site_id')->pluck('ms', 'site_id');
        $firing = AlertRule::query()->where('enabled', true)->where('state', AlertRule::FIRING)->select('site_id', DB::raw('count(*) as n'))->groupBy('site_id')->pluck('n', 'site_id');

        $lines = [];
        $metric = function (string $name, string $type, string $help, iterable $samples) use (&$lines) {
            $lines[] = "# HELP {$name} {$help}";
            $lines[] = "# TYPE {$name} {$type}";
            foreach ($samples as [$labels, $value]) {
                $lines[] = $name.$this->labels($labels).' '.(is_float($value) ? round($value, 3) : (int) $value);
            }
        };

        $perSite = fn (callable $value) => $sites->map(fn (Site $s) => [['site' => $s->domain], $value($s)])->all();

        $metric('analytics_site_up', 'gauge', '1 if the last uptime check succeeded, 0 if it failed.',
            $sites->filter(fn ($s) => $s->uptime_enabled && $s->uptime_status)->map(fn ($s) => [['site' => $s->domain], $s->uptime_status === 'up' ? 1 : 0])->all());
        $metric('analytics_site_response_ms', 'gauge', 'Average successful response time over the last hour.',
            $sites->filter(fn ($s) => isset($response[$s->id]))->map(fn ($s) => [['site' => $s->domain], (float) $response[$s->id]])->all());
        $metric('analytics_pageviews_today', 'gauge', 'Pageviews recorded since midnight (server time).', $perSite(fn ($s) => $pageviews[$s->id]->n ?? 0));
        $metric('analytics_visitors_today', 'gauge', 'Unique visitors since midnight (server time).', $perSite(fn ($s) => $pageviews[$s->id]->v ?? 0));
        $metric('analytics_js_errors_today', 'gauge', 'JavaScript errors captured since midnight.', $perSite(fn ($s) => $errors[$s->id] ?? 0));
        $metric('analytics_alerts_firing', 'gauge', 'Alert rules currently firing.', $perSite(fn ($s) => $firing[$s->id] ?? 0));
        $metric('analytics_system_exceptions_unresolved', 'gauge', 'Distinct unresolved application exceptions.', [[[], SystemException::where('status', 'unresolved')->count()]]);
        $metric('analytics_failed_jobs', 'gauge', 'Rows in failed_jobs.', [[[], Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0]]);

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; version=0.0.4; charset=utf-8']);
    }

    /** @param  array<string, string>  $labels */
    private function labels(array $labels): string
    {
        if ($labels === []) {
            return '';
        }

        $pairs = array_map(
            fn ($key, $value) => $key.'="'.str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $value).'"',
            array_keys($labels),
            $labels,
        );

        return '{'.implode(',', $pairs).'}';
    }
}
