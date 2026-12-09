<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\Site;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Super-admin management of user accounts and the data they own.
 *
 * Admins work at account level only: create, edit, suspend, export,
 * delete all collected data, delete the account. A user's sites are shown
 * read-only (domain and data totals); there are no per-site actions and
 * no way into a dashboard. Every change is written to admin_activities.
 *
 * Other super admins, and the acting admin's own account, cannot be
 * suspended or deleted here; revoke the flag from the console first.
 */
class UserController extends Controller
{
    public const FILTERS = [
        'all' => 'All',
        'active' => 'Active',
        'suspended' => 'Suspended',
        'unverified' => 'Unverified',
        'admins' => 'Super admins',
    ];

    public function index(Request $request): View
    {
        $filter = array_key_exists($request->query('filter'), self::FILTERS) ? $request->query('filter') : 'all';
        $search = trim((string) $request->query('q'));

        $users = User::query()
            ->withCount('sites')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($filter === 'active', fn ($q) => $q->whereNull('suspended_at'))
            ->when($filter === 'suspended', fn ($q) => $q->whereNotNull('suspended_at'))
            ->when($filter === 'unverified', fn ($q) => $q->whereNull('email_verified_at'))
            ->when($filter === 'admins', fn ($q) => $q->where('is_super_admin', true))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'filter' => $filter,
            'search' => $search,
            'counts' => [
                'all' => User::count(),
                'active' => User::whereNull('suspended_at')->count(),
                'suspended' => User::whereNotNull('suspended_at')->count(),
                'unverified' => User::whereNull('email_verified_at')->count(),
                'admins' => User::where('is_super_admin', true)->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.users.create');
    }

    /**
     * Creates the account with a random password and emails a password
     * reset link, so the admin never knows or sends a password.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'verified' => ['boolean'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Str::password(32),
        ]);

        if ($request->boolean('verified')) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        Password::sendResetLink(['email' => $user->email]);
        AdminActivity::record($request->user(), $user, 'created', 'Created the account and sent a set-password link');

        return redirect()->route('admin.users.show', $user)
            ->with('status', "Account created. {$user->email} has been emailed a link to set their password.");
    }

    public function show(User $user): View
    {
        $sites = $user->sites()
            ->withCount(['events', 'errorEvents', 'uptimeChecks', 'goals', 'alertRules'])
            ->withMax('events', 'occurred_at')
            ->orderBy('domain')
            ->get();

        return view('admin.users.show', [
            'user' => $user,
            'sites' => $sites,
            'protected' => $this->protectionReason(request()->user(), $user),
            'activity' => AdminActivity::query()
                ->with('actor:id,name,email')
                ->where('subject_id', $user->id)
                ->latest('created_at')
                ->limit(20)
                ->get(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'verified' => ['boolean'],
        ]);

        $user->fill(['name' => $validated['name'], 'email' => $validated['email']]);
        $verified = $request->boolean('verified');
        if ($verified !== ($user->email_verified_at !== null)) {
            $user->email_verified_at = $verified ? now() : null;
        }

        $changes = array_keys($user->getDirty());
        if ($changes === []) {
            return back()->with('status', 'Nothing changed.');
        }

        $user->save();
        AdminActivity::record($request->user(), $user, 'updated', 'Updated '.collect($changes)
            ->map(fn ($c) => ['email_verified_at' => 'email verification'][$c] ?? $c)
            ->join(', ', ' and '));

        return back()->with('status', 'Account updated.');
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        if ($reason = $this->protectionReason($request->user(), $user)) {
            return back()->with('error', $reason);
        }

        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $user->forceFill(['suspended_at' => now(), 'suspension_reason' => $validated['reason'] ?? null])->save();
        $this->endSessions($user);
        AdminActivity::record($request->user(), $user, 'suspended', 'Suspended the account'.(empty($validated['reason']) ? '' : ': '.$validated['reason']));

        return back()->with('status', 'Account suspended and signed out. Their sites keep collecting data.');
    }

    public function unsuspend(Request $request, User $user): RedirectResponse
    {
        $user->forceFill(['suspended_at' => null, 'suspension_reason' => null])->save();
        AdminActivity::record($request->user(), $user, 'reactivated', 'Reactivated the account');

        return back()->with('status', 'Account reactivated.');
    }

    public function sendPasswordReset(Request $request, User $user): RedirectResponse
    {
        $status = Password::sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            return back()->with('error', __($status));
        }

        AdminActivity::record($request->user(), $user, 'password_reset', 'Sent a password reset link');

        return back()->with('status', "Password reset link sent to {$user->email}.");
    }

    /**
     * Everything the account owns except raw pageview rows: profile, site
     * settings, goals, alert rules and daily totals. Raw rows are available
     * to the owner from each site's Export page.
     */
    public function export(Request $request, User $user): StreamedResponse
    {
        AdminActivity::record($request->user(), $user, 'exported', 'Exported account data');

        $data = [
            'exported_at' => now()->toIso8601String(),
            'account' => $user->only(['id', 'name', 'email', 'email_verified_at', 'created_at', 'last_login_at', 'suspended_at']),
            'sites' => $user->sites()->with(['goals', 'alertRules'])->get()->map(fn (Site $site) => [
                'site' => $site->only(['id', 'name', 'domain', 'timezone', 'created_at', 'error_tracking_enabled', 'uptime_enabled', 'uptime_url']),
                'goals' => $site->goals->map->only(['name', 'type', 'match']),
                'alert_rules' => $site->alertRules->map->only(['name', 'metric', 'operator', 'threshold', 'window_minutes', 'enabled']),
                'daily_stats' => $site->dailyStats()->orderBy('date')->get()->map->only(['date', 'visitors', 'pageviews', 'sessions', 'bounces', 'total_duration_seconds']),
            ]),
        ];

        $name = 'account-'.$user->id.'-'.now()->format('Y-m-d').'.json';

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)),
            $name,
            ['Content-Type' => 'application/json'],
        );
    }

    /**
     * Deletes everything collected for the account's sites (traffic,
     * custom events, errors, uptime history) and keeps the account and the
     * sites' settings, so tracking carries on from zero. For a reset on
     * the user's request.
     */
    public function purgeData(Request $request, User $user): RedirectResponse
    {
        $request->validateWithBag('dataDeletion', [
            'confirm_email' => ['required', 'string', Rule::in([$user->email])],
        ], ['confirm_email.in' => 'Type the account email exactly to confirm.']);

        $sites = $user->sites()->get();

        DB::transaction(function () use ($sites) {
            foreach ($sites as $site) {
                foreach (['events', 'dailyStats', 'statBreakdowns', 'customEvents', 'errorGroups', 'errorEvents', 'uptimeChecks', 'uptimeIncidents', 'webVitals'] as $relation) {
                    $site->{$relation}()->delete();
                }
                $site->forceFill(['uptime_status' => null, 'uptime_checked_at' => null, 'uptime_status_changed_at' => null])->save();
            }
        });

        AdminActivity::record($request->user(), $user, 'purged_data', 'Deleted collected data for '.$sites->count().' '.Str::plural('site', $sites->count()));

        return back()->with('status', 'All collected data deleted. The account and its site settings were kept.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($reason = $this->protectionReason($request->user(), $user)) {
            return back()->with('error', $reason);
        }

        $request->validateWithBag('userDeletion', [
            'confirm_email' => ['required', 'string', Rule::in([$user->email])],
        ], ['confirm_email.in' => 'Type the account email exactly to confirm.']);

        DB::transaction(function () use ($request, $user) {
            AdminActivity::record($request->user(), $user, 'deleted', 'Deleted the account, '.$user->sites()->count().' sites and all their data');
            $this->endSessions($user);
            $user->sites()->get()->each->delete();
            $user->delete();
        });

        return redirect()->route('admin.users.index')->with('status', "{$user->email} and all their data deleted.");
    }

    /** Why an admin may not suspend or delete this account, or null if they may. */
    private function protectionReason(User $actor, User $user): ?string
    {
        return match (true) {
            $actor->is($user) => 'You cannot suspend or delete your own account here.',
            $user->isSuperAdmin() => 'This is a super admin. Revoke it first with: php artisan create:super-admin --email='.$user->email.' --revoke',
            default => null,
        };
    }

    private function endSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}
