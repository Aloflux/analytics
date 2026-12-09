<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ViewAsUser;
use App\Models\AdminActivity;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ViewAsController extends Controller
{
    public function start(Request $request, User $user): RedirectResponse
    {
        $admin = $request->user();

        $problem = match (true) {
            $admin->is($user) => 'You cannot view as yourself.',
            $user->isSuperAdmin() => 'You cannot view as another super admin.',
            $user->isSuspended() => 'Reactivate the account before viewing as it.',
            default => null,
        };

        if ($problem) {
            return back()->with('error', $problem);
        }

        $request->session()->put(ViewAsUser::SESSION_KEY, [
            'admin_id' => $admin->id,
            'user_id' => $user->id,
            'started_at' => now()->getTimestamp(),
        ]);

        AdminActivity::record($admin, $user, 'viewed_as', 'Viewed the app as this account (read-only)');

        return redirect()->route('sites.index');
    }

    public function stop(Request $request): RedirectResponse
    {
        $state = $request->session()->pull(ViewAsUser::SESSION_KEY);
        $user = is_array($state) ? User::find($state['user_id'] ?? null) : null;

        return $user
            ? redirect()->route('admin.users.show', $user)->with('status', "Stopped viewing as {$user->email}.")
            : redirect()->route('dashboard');
    }
}
