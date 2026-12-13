<?php

namespace App\Http\Controllers;

use App\Models\Site;
use Illuminate\Http\RedirectResponse;

/**
 * Optional key for POST /api/collect/server-error. Without one, reports
 * are routed by domain; with one, only reports carrying it are accepted.
 * Creating a key replaces the old one.
 */
class SiteServerKeyController extends Controller
{
    public function store(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $replaced = $site->server_key !== null;
        $site->regenerateServerKey();

        return redirect()->to(route('sites.edit', $site).'#server-errors')
            ->with('status', $replaced ? 'New server key created. The old one stops working now.' : 'Server errors now require this key.');
    }

    public function destroy(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $site->forceFill(['server_key' => null])->saveQuietly();

        return redirect()->to(route('sites.edit', $site).'#server-errors')
            ->with('status', 'Key removed. Server errors naming this domain are accepted again.');
    }
}
