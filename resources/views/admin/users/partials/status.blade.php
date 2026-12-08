@if ($user->isSuspended())
    <span class="chip whitespace-nowrap !border-danger/30 !bg-danger-soft !text-danger"><i class="bx bx-block text-sm"></i> Suspended</span>
@elseif (! $user->email_verified_at)
    <span class="chip whitespace-nowrap !border-warning/30 !bg-warning-soft !text-warning">Unverified</span>
@else
    <span class="chip whitespace-nowrap !border-success/30 !bg-success-soft !text-success">Active</span>
@endif
@if ($user->isSuperAdmin())
    <span class="chip whitespace-nowrap !border-accent/30 !bg-accent-soft !text-accent-ink"><i class="bx bx-shield-quarter text-sm"></i> Super admin</span>
@endif
