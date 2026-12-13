<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Analytics\GeoLocator;
use App\Services\Analytics\HttpGeoLocator;
use App\Services\Analytics\NullGeoLocator;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GeoLocator::class, function ($app) {
            return match ($app['config']->get('analytics.geoip_driver')) {
                'null' => $app->make(NullGeoLocator::class),
                default => $app->make(HttpGeoLocator::class),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Super admins manage users (Admin → Users) and see the System page.
        // They get no extra rights over sites: SitePolicy stays owner-only.
        Gate::define('super-admin', fn ($user) => $user->isSuperAdmin());

        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        // Generous but bounded: protects the ingestion endpoint from abuse
        // without needing per-site auth, which the tracking snippet can't
        // hold secretly anyway (it's public JS on the customer's page).
        RateLimiter::for('analytics-ingest', function ($request) {
            $device = $request->ip().'|'.(string) $request->userAgent();

            return [
                Limit::perMinute(300)->by($request->ip()),
                Limit::perMinute(60)->by($device),
            ];
        });

        // Backend error reports: one site's server sends from few IPs, so
        // allow more than the browser limit, per key or domain and per IP.
        RateLimiter::for('server-errors', function ($request) {
            $key = (string) ($request->bearerToken() ?? $request->header('X-Analytics-Key'));
            $source = $key !== '' ? 'key|'.hash('sha256', $key) : 'domain|'.strtolower((string) $request->input('domain', parse_url((string) $request->input('url'), PHP_URL_HOST)));

            return [
                Limit::perMinute(600)->by($source.'|'.$request->ip()),
                Limit::perMinute(1200)->by('ip|'.$request->ip()),
            ];
        });
    }
}
