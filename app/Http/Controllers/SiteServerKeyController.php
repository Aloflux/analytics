<?php

namespace App\Http\Controllers;

use App\Models\Site;
use Illuminate\Http\RedirectResponse;

/**
 * The key a site's backend uses to report server-side exceptions to
 * POST /api/collect/server-error. Creating one replaces the old key.
 */
class SiteServerKeyController extends Controller
{
    public function store(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $replaced = $site->server_key !== null;
        $site->regenerateServerKey();

        return redirect()->to(route('sites.edit', $site).'#server-errors')
            ->with('status', $replaced ? 'New server key created. The old one stops working now.' : 'Server key created.');
    }

    public function destroy(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $site->forceFill(['server_key' => null])->saveQuietly();

        return redirect()->to(route('sites.edit', $site).'#server-errors')
            ->with('status', 'Server key revoked. Server errors are no longer accepted for this site.');
    }
}
