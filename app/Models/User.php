<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'suspended_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * Super admins manage user accounts (Admin → Users) and see the System
     * page. They do not get access to other users' sites. The flag is
     * deliberately not mass assignable: it is only set from the console
     * (php artisan create:super-admin).
     */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin;
    }

    /**
     * Suspended accounts cannot sign in and are signed out of open sessions.
     * Their sites keep collecting data.
     */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** Sites this user owns. */
    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }

    /** Sites other owners have shared with this user. */
    public function memberships(): HasMany
    {
        return $this->hasMany(SiteMember::class);
    }

    /**
     * Every site this user can open: the ones they own plus the ones
     * shared with them.
     *
     * @return Builder<Site>
     */
    public function accessibleSites(): Builder
    {
        return Site::query()->where(fn (Builder $query) => $query
            ->where('user_id', $this->id)
            ->orWhereIn('id', SiteMember::query()->select('site_id')->where('user_id', $this->id)));
    }
}
