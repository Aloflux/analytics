<?php

namespace App\Models;

use App\Services\Analytics\CollectSiteCache;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Site extends Model
{
    /** @use HasFactory<\Database\Factories\SiteFactory> */
    use HasFactory;

    public const SUBDOMAINS_NONE = 'none';
    public const SUBDOMAINS_ALL = 'all';
    public const SUBDOMAINS_SELECTED = 'selected';

    public const UP = 'up';
    public const DOWN = 'down';

    protected $fillable = [
        'name', 'domain', 'subdomain_mode', 'included_subdomains', 'timezone',
        'error_tracking_enabled', 'uptime_enabled', 'uptime_url', 'uptime_paths', 'uptime_alerts_enabled',
    ];

    protected $hidden = ['server_key'];

    protected $attributes = [
        'subdomain_mode' => self::SUBDOMAINS_NONE,
        'error_tracking_enabled' => true,
        'uptime_enabled' => true,
        'uptime_alerts_enabled' => true,
    ];

    protected $casts = [
        'included_subdomains' => 'array',
        'uptime_paths' => 'array',
        'server_key' => 'encrypted',
        'error_tracking_enabled' => 'boolean',
        'uptime_enabled' => 'boolean',
        'uptime_alerts_enabled' => 'boolean',
        'uptime_checked_at' => 'datetime',
        'uptime_status_changed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => CollectSiteCache::forget());
        static::deleted(fn () => CollectSiteCache::forget());

        static::creating(function (Site $site) {
            $site->public_id ??= (string) Str::ulid()->toBase32();
            $site->public_id = substr($site->public_id, -10);
        });
    }

    /**
     * Reduce whatever the user (or tracker) supplied to a bare lowercase
     * host: drops scheme, credentials, path, query, port, trailing dot,
     * surrounding whitespace, and a leading "www.".
     * "https://Blog.Example.com:443/news?x=1" → "blog.example.com".
     */
    public static function normalizeDomain(?string $value): string
    {
        $value = strtolower(trim((string) $value));
        $value = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $value);
        $value = preg_replace('#^[^@/]*@#', '', $value);
        $value = preg_split('#[/?\#]#', $value, 2)[0];
        $value = preg_replace('#:\d+$#', '', $value);
        $value = rtrim($value, '.');

        return preg_replace('#^www\.#', '', $value);
    }

    /**
     * Whether this site collects traffic from any of its subdomains.
     */
    public function includesSubdomains(): bool
    {
        return in_array($this->subdomain_mode, [self::SUBDOMAINS_ALL, self::SUBDOMAINS_SELECTED], true);
    }

    /**
     * Whether $host is this site's domain, or a subdomain the owner has
     * opted in to counting here ("all", or listed under "selected").
     */
    public function coversHost(?string $host): bool
    {
        $host = self::normalizeDomain($host);

        if ($host === '') {
            return false;
        }

        if ($host === $this->domain) {
            return true;
        }

        if (! str_ends_with($host, '.'.$this->domain)) {
            return false;
        }

        return match ($this->subdomain_mode) {
            self::SUBDOMAINS_ALL => true,
            self::SUBDOMAINS_SELECTED => in_array($host, $this->included_subdomains ?? [], true),
            default => false,
        };
    }

    /**
     * Other sites owned by the same user that are subdomains of this one,
     * offered as choices for "selected" mode.
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    public function knownSubdomains()
    {
        return self::query()
            ->where('user_id', $this->user_id)
            ->where('domain', 'like', '%.'.$this->domain)
            ->orderBy('domain')
            ->pluck('domain')
            ->merge($this->included_subdomains ?? [])
            ->unique()
            ->sort()
            ->values();
    }

    /**
     * Parent sites (same owner) that also count this site's traffic.
     *
     * @return \Illuminate\Support\Collection<int, Site>
     */
    public function parentSitesCountingThis()
    {
        $labels = explode('.', $this->domain);
        $parents = [];

        while (count($labels) > 2) {
            array_shift($labels);
            $parents[] = implode('.', $labels);
        }

        return self::query()
            ->where('user_id', $this->user_id)
            ->whereIn('domain', $parents)
            ->get()
            ->filter(fn (Site $parent) => $parent->coversHost($this->domain))
            ->values();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function dailyStats(): HasMany
    {
        return $this->hasMany(DailyStat::class);
    }

    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }

    public function customEvents(): HasMany
    {
        return $this->hasMany(CustomEvent::class);
    }

    public function errorGroups(): HasMany
    {
        return $this->hasMany(ErrorGroup::class);
    }

    public function errorEvents(): HasMany
    {
        return $this->hasMany(ErrorEvent::class);
    }

    public function uptimeChecks(): HasMany
    {
        return $this->hasMany(UptimeCheck::class);
    }

    public function alertRules(): HasMany
    {
        return $this->hasMany(AlertRule::class);
    }

    public function uptimeIncidents(): HasMany
    {
        return $this->hasMany(UptimeIncident::class);
    }

    /**
     * The URL the uptime monitor requests: the custom one from settings,
     * or the site's homepage over HTTPS.
     */
    public function uptimeTarget(): string
    {
        return $this->uptime_url ?: 'https://'.$this->domain;
    }

    /**
     * A new key for POST /api/collect/server-error, replacing any old one.
     * The site id is part of the key so it can be looked up without
     * decrypting every site's key.
     */
    public function regenerateServerKey(): string
    {
        $key = 'srv_'.$this->id.'_'.\Illuminate\Support\Str::random(40);
        $this->forceFill(['server_key' => $key])->saveQuietly();

        return $key;
    }

    /** The site a server key belongs to, or null when the key is unknown. */
    public static function findByServerKey(?string $key): ?self
    {
        if (! is_string($key) || ! preg_match('/^srv_(\d+)_[A-Za-z0-9]{40}$/', $key, $m)) {
            return null;
        }

        $site = static::find((int) $m[1]);

        return $site && is_string($site->server_key) && hash_equals($site->server_key, $key) ? $site : null;
    }

    /**
     * Every URL the uptime monitor requests: the main target first, then
     * the extra pages from settings. The site counts as down when any of
     * them fails, so an error on /checkout is caught even while the
     * homepage is fine.
     *
     * @return list<string>
     */
    public function uptimeTargets(): array
    {
        return array_values(array_unique([$this->uptimeTarget(), ...($this->uptime_paths ?? [])]));
    }

    public function webVitals(): HasMany
    {
        return $this->hasMany(WebVital::class);
    }

    public function notificationChannels(): HasMany
    {
        return $this->hasMany(NotificationChannel::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(SiteMember::class);
    }

    /**
     * The user's role on this site: "owner", "editor", "viewer", or null
     * when they have no access.
     */
    public function roleOf(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        if ($user->id === $this->user_id) {
            return 'owner';
        }

        $member = $this->relationLoaded('members')
            ? $this->members->firstWhere('user_id', $user->id)
            : $this->members()->where('user_id', $user->id)->first();

        return $member?->role;
    }

    /**
     * Who gets alert and downtime emails: the owner and every editor,
     * skipping suspended accounts.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public function alertRecipients()
    {
        $members = $this->relationLoaded('members') ? $this->members->loadMissing('user') : $this->members()->with('user')->get();
        $editors = $members->where('role', SiteMember::EDITOR)->pluck('user');

        return collect([$this->user])->merge($editors)
            ->filter(fn (?User $user) => $user && ! $user->isSuspended())
            ->unique('id')
            ->values();
    }

    public function statBreakdowns(): HasMany
    {
        return $this->hasMany(StatBreakdown::class);
    }

    /**
     * The salt used to hash visitor IP+UA into a daily-rotating anonymous
     * fingerprint. Rotating it daily means the same visitor cannot be
     * correlated across days, which is the core of the no-cookie,
     * privacy-friendly tracking approach.
     */
    public function currentSalt(): string
    {
        return hash('sha256', $this->id.'|'.$this->created_at.'|'.now()->toDateString());
    }

    /**
     * First calendar day that has any stored analytics for this site
     * (site creation, a rollup row, or a raw event — whichever is oldest).
     */
    public function firstAnalyticsDate(): Carbon
    {
        $dates = array_filter([
            $this->created_at?->toDateString(),
            $this->dailyStats()->min('date'),
            ($occurredAt = $this->events()->min('occurred_at'))
                ? Carbon::parse($occurredAt)->toDateString()
                : null,
        ]);

        return Carbon::parse($dates === [] ? today()->toDateString() : min($dates))->startOfDay();
    }
}
