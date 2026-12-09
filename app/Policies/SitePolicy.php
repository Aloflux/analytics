<?php

namespace App\Policies;

use App\Models\Site;
use App\Models\SiteMember;
use App\Models\User;

/**
 * Owner: everything. Editor: everything except deleting the site and
 * managing who has access. Viewer: reports only.
 */
class SitePolicy
{
    /**
     * Super admins manage accounts, not sites: they can't view, create or
     * change any site, including ones they owned before being promoted.
     */
    public function before(User $user): ?bool
    {
        return $user->isSuperAdmin() ? false : null;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Site $site): bool
    {
        return $site->roleOf($user) !== null;
    }

    public function create(User $user): bool
    {
        return true;
    }

    /** Settings, goals, alert rules, channels, issue status, manual checks. */
    public function update(User $user, Site $site): bool
    {
        return in_array($site->roleOf($user), ['owner', SiteMember::EDITOR], true);
    }

    public function delete(User $user, Site $site): bool
    {
        return $user->id === $site->user_id;
    }

    /** Add people, change their role, remove them. */
    public function manageMembers(User $user, Site $site): bool
    {
        return $user->id === $site->user_id;
    }
}
