<?php

namespace App\Models;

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

    protected $fillable = ['name', 'domain', 'include_subdomains', 'timezone'];

    protected $casts = [
        'include_subdomains' => 'boolean',
    ];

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
     * Whether $host is this site's domain or (when subdomains are
     * included) any subdomain of it.
     */
    public function coversHost(?string $host): bool
    {
        $host = self::normalizeDomain($host);

        if ($host === '') {
            return false;
        }

        return $host === $this->domain
            || ($this->include_subdomains && str_ends_with($host, '.'.$this->domain));
    }

    protected static function booted(): void
    {
        static::saved(fn () => \App\Services\Analytics\CollectSiteCache::forget());
        static::deleted(fn () => \App\Services\Analytics\CollectSiteCache::forget());

        static::creating(function (Site $site) {
            $site->public_id ??= (string) Str::ulid()->toBase32();
            $site->public_id = substr($site->public_id, -10);
        });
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
