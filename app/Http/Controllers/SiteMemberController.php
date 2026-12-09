<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\SiteMember;
use App\Models\User;
use App\Notifications\SiteShared;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Who besides the owner can open a site. People are added by the email
 * of an existing account; they get an email with a link to the site.
 */
class SiteMemberController extends Controller
{
    public function index(Request $request, Site $site): View
    {
        $this->authorize('view', $site);

        return view('sites.members', [
            'site' => $site,
            'members' => $site->members()->with('user')->get()->sortBy(fn (SiteMember $m) => mb_strtolower($m->user->name))->values(),
            'canManage' => $request->user()->can('manageMembers', $site),
            'myRole' => $site->roleOf($request->user()),
        ]);
    }

    public function store(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('manageMembers', $site);

        $validated = $request->validateWithBag('member', [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::in(array_keys(SiteMember::ROLES))],
        ]);

        $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($validated['email']))])->first();

        $problem = match (true) {
            $user === null => 'There’s no account with that email. Ask them to sign up first, then add them here.',
            $user->id === $site->user_id => 'That’s you. You already own this site.',
            $user->isSuperAdmin() => 'Super admin accounts can’t be added to sites.',
            $user->isSuspended() => 'That account is suspended.',
            $site->members()->where('user_id', $user->id)->exists() => 'They already have access. Change their role below instead.',
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['email' => $problem])->errorBag('member');
        }

        $site->members()->create([
            'user_id' => $user->id,
            'role' => $validated['role'],
            'added_by' => $request->user()->id,
        ]);

        $user->notify(new SiteShared($site, $request->user(), $validated['role']));

        return back()->with('status', "{$user->name} can now ".($validated['role'] === SiteMember::EDITOR ? 'view and edit' : 'view')." {$site->name}.");
    }

    public function update(Request $request, Site $site, SiteMember $member): RedirectResponse
    {
        $this->authorize('manageMembers', $site);
        abort_unless($member->site_id === $site->id, 404);

        $member->update($request->validate(['role' => ['required', Rule::in(array_keys(SiteMember::ROLES))]]));

        return back()->with('status', "{$member->user->name} is now ".($member->role === SiteMember::EDITOR ? 'an editor' : 'a viewer').'.');
    }

    /** The owner removes someone, or a member leaves. */
    public function destroy(Request $request, Site $site, SiteMember $member): RedirectResponse
    {
        abort_unless($member->site_id === $site->id, 404);

        $leaving = $member->user_id === $request->user()->id;

        if (! $leaving) {
            $this->authorize('manageMembers', $site);
        }

        $member->delete();

        return $leaving
            ? redirect()->route('sites.index')->with('status', "You left {$site->name}.")
            : back()->with('status', "{$member->user->name} no longer has access to {$site->name}.");
    }
}
