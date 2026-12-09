<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A place a site's alerts are posted besides email: a Slack or Discord
 * incoming webhook, or any HTTPS endpoint (signed JSON).
 */
class NotificationChannel extends Model
{
    public const SLACK = 'slack';
    public const DISCORD = 'discord';
    public const WEBHOOK = 'webhook';

    public const TYPES = [
        self::SLACK => ['label' => 'Slack', 'icon' => 'bxl-slack', 'placeholder' => 'https://hooks.slack.com/services/…'],
        self::DISCORD => ['label' => 'Discord', 'icon' => 'bxl-discord-alt', 'placeholder' => 'https://discord.com/api/webhooks/…'],
        self::WEBHOOK => ['label' => 'Webhook', 'icon' => 'bx-link', 'placeholder' => 'https://example.com/hooks/lookvale'],
    ];

    public const EVENTS = [
        'alert.firing' => 'Alert rule starts firing',
        'alert.resolved' => 'Alert rule resolves',
        'uptime.down' => 'Site goes down',
        'uptime.up' => 'Site recovers',
        'issue.new' => 'New error issue',
        'issue.regressed' => 'Resolved issue comes back',
    ];

    protected $fillable = ['type', 'name', 'url', 'events', 'enabled'];

    protected $hidden = ['url', 'secret'];

    protected function casts(): array
    {
        return [
            'url' => 'encrypted',
            'events' => 'array',
            'enabled' => 'boolean',
            'last_ok' => 'boolean',
            'last_sent_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (NotificationChannel $channel) {
            if ($channel->type === self::WEBHOOK) {
                $channel->secret ??= Str::random(40);
            }
        });
    }

    /**
     * Why $url can't be used for $type, or null when it can. Slack and
     * Discord URLs must be their official webhook hosts, so a channel
     * can't be used to make the server call arbitrary addresses.
     */
    public static function urlProblem(string $type, string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');

        return match ($type) {
            self::SLACK => $scheme === 'https' && $host === 'hooks.slack.com' && str_starts_with($parts['path'] ?? '', '/')
                ? null : 'Use a Slack incoming webhook URL (https://hooks.slack.com/…).',
            self::DISCORD => $scheme === 'https' && in_array($host, ['discord.com', 'discordapp.com', 'ptb.discord.com', 'canary.discord.com'], true)
                && str_starts_with($parts['path'] ?? '', '/api/webhooks/')
                ? null : 'Use a Discord webhook URL (https://discord.com/api/webhooks/…).',
            self::WEBHOOK => $scheme === 'https' || ($scheme === 'http' && config('analytics.uptime.allow_private_hosts'))
                ? null : 'Webhook URLs must use https.',
            default => 'Unknown channel type.',
        };
    }

    public function wants(string $event): bool
    {
        return $this->enabled && in_array($event, $this->events ?? [], true);
    }

    /** The URL with its secret path hidden, for display. */
    public function maskedUrl(): string
    {
        $parts = parse_url((string) $this->url);
        $path = $parts['path'] ?? '';

        return ($parts['host'] ?? '').(strlen($path) > 12 ? substr($path, 0, 10).'…' : $path);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
