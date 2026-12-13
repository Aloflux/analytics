<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An "issue": every occurrence of the same error on a site, grouped by
 * fingerprint (error type + normalised message + script or source file).
 * The origin says where it was caught: in the visitor's browser by
 * tracker.js, or on the site's server by its own exception handler.
 */
class ErrorGroup extends Model
{
    public const UNRESOLVED = 'unresolved';
    public const RESOLVED = 'resolved';
    public const IGNORED = 'ignored';

    public const STATUSES = [self::UNRESOLVED, self::RESOLVED, self::IGNORED];

    public const BROWSER = 'browser';
    public const SERVER = 'server';

    protected $fillable = [
        'site_id', 'origin', 'fingerprint', 'type', 'message', 'source', 'status',
        'occurrences', 'first_seen_at', 'last_seen_at', 'resolved_at',
        'first_release', 'last_release', 'regressed_release', 'regressed_at',
    ];

    protected function casts(): array
    {
        return [
            'occurrences' => 'integer',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'resolved_at' => 'datetime',
            'regressed_at' => 'datetime',
        ];
    }

    /**
     * Same error, same group: numbers, hex ids and quoted values are
     * replaced so "Cannot read 'x' of item 42" and "... item 43" match,
     * and cache-busting query strings are dropped from the script URL.
     */
    public static function fingerprint(string $type, string $message, ?string $source, string $origin = self::BROWSER): string
    {
        $message = preg_replace([
            '/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i',
            '/\b0x[0-9a-f]+\b/i',
            '/\d+/',
            '/(["\'`]).*?\1/',
        ], ['<uuid>', '<hex>', '<n>', '<str>'], $message);

        $source = $source ? preg_split('/[?#]/', $source, 2)[0] : '';

        $parts = [$type, trim($message), $source];

        // Browser fingerprints are unchanged from before origins existed.
        return sha1(implode('|', $origin === self::SERVER ? [self::SERVER, ...$parts] : $parts));
    }

    public function isServer(): bool
    {
        return $this->origin === self::SERVER;
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ErrorEvent::class);
    }
}
