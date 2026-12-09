<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * "View as": a super admin sees the app exactly as another account does,
 * read-only. The admin stays the signed-in user in the session; for each
 * request the guard is pointed at the viewed account, then pointed back
 * before the session is saved.
 *
 * Only page loads are allowed. Anything that would change data is refused,
 * and so are data downloads.
 */
class ViewAsUser
{
    public const SESSION_KEY = 'view_as';

    /** Minutes before a view-as session ends on its own. */
    public const LIFETIME = 60;

    /** Routes that work while viewing as someone (all ending the view). */
    private const ALLOWED_WRITES = ['view-as.stop', 'logout'];

    /** Read-only routes that still hand over data, so they stay closed. */
    private const BLOCKED_READS = ['sites.export.download'];

    public function handle(Request $request, Closure $next): Response
    {
        $state = $request->session()->get(self::SESSION_KEY);

        if (! $state) {
            return $next($request);
        }

        $admin = $request->user();
        $target = $this->target($admin, $state);

        if (! $target) {
            $request->session()->forget(self::SESSION_KEY);

            return $next($request);
        }

        if ($request->routeIs('logout')) {
            $request->session()->forget(self::SESSION_KEY);

            return $next($request);
        }

        if ($request->routeIs(...self::BLOCKED_READS)
            || (! $request->isMethodSafe() && ! $request->routeIs(...self::ALLOWED_WRITES))) {
            $message = "You're viewing as {$target->email}. Changes and downloads are turned off.";

            if ($request->expectsJson()) {
                abort(403, $message);
            }

            return back(fallback: route('sites.index'))->with('error', $message);
        }

        $request->attributes->set('view_as_admin', $admin);
        Auth::guard('web')->setUser($target);

        try {
            return $next($request);
        } finally {
            // Hand the guard back so the session (and its user_id) stay the admin's.
            Auth::guard('web')->setUser($admin);
        }
    }

    /** The account being viewed, or null when the view-as state is no longer valid. */
    private function target(?User $admin, mixed $state): ?User
    {
        if (! $admin?->isSuperAdmin() || ! is_array($state)
            || ($state['admin_id'] ?? null) !== $admin->id
            || ($state['started_at'] ?? 0) < now()->subMinutes(self::LIFETIME)->getTimestamp()) {
            return null;
        }

        $target = User::find($state['user_id'] ?? null);

        return $target && ! $target->isSuperAdmin() && ! $target->isSuspended() ? $target : null;
    }
}
