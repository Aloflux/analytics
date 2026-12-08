<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Super admins run the platform; they don't own or open sites. Page visits
 * to site routes go to the admin overview, anything else is refused.
 * SitePolicy enforces the same rule for every site action.
 */
class KeepSuperAdminsOutOfSites
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isSuperAdmin()) {
            abort_unless($request->isMethod('GET'), 403, 'Super admins do not manage sites.');

            return redirect()->route('admin.home');
        }

        return $next($request);
    }
}
