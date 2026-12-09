<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The full super-admin audit trail across every account. */
class ActivityController extends Controller
{
    public const ACTIONS = [
        'created' => 'Created account',
        'updated' => 'Updated account',
        'suspended' => 'Suspended',
        'reactivated' => 'Reactivated',
        'password_reset' => 'Password reset sent',
        'exported' => 'Exported data',
        'viewed_as' => 'Viewed as',
        'purged_data' => 'Deleted collected data',
        'deleted' => 'Deleted account',
    ];

    public function __invoke(Request $request): View
    {
        $action = array_key_exists($request->query('action'), self::ACTIONS) ? $request->query('action') : null;
        $actor = $request->integer('admin') ?: null;
        $search = trim((string) $request->query('q'));

        return view('admin.activity', [
            'entries' => AdminActivity::query()
                ->with(['actor:id,name,email', 'subject:id,name'])
                ->when($action, fn ($q) => $q->where('action', $action))
                ->when($actor, fn ($q) => $q->where('actor_id', $actor))
                ->when($search !== '', fn ($q) => $q->where('subject_email', 'like', "%{$search}%"))
                ->latest('created_at')
                ->latest('id')
                ->paginate(50)
                ->withQueryString(),
            'admins' => User::whereIn('id', AdminActivity::query()->select('actor_id')->distinct())->orderBy('name')->get(['id', 'name']),
            'action' => $action,
            'actor' => $actor,
            'search' => $search,
        ]);
    }
}
