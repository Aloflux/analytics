<?php

namespace App\Services\Monitoring;

use App\Models\NotificationChannel;
use App\Models\Site;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Posts a site's alerts to its Slack, Discord and webhook channels.
 *
 * $message keys: title, text, url (link back to the app), tone
 * (danger | warning | success | info), fields (label => value) and data
 * (extra machine-readable values for generic webhooks).
 *
 * Inside a web request, delivery waits until the response has been sent,
 * so a slow endpoint never holds up the tracker. From the scheduler and
 * tests it happens straight away. A failed delivery is recorded on the
 * channel and shown in the UI; it is not retried.
 */
class ChannelNotifier
{
    private const COLORS = ['danger' => '#e5484d', 'warning' => '#f5a524', 'success' => '#30a46c', 'info' => '#3e63dd'];

    public function __construct(private readonly UptimeMonitor $monitor)
    {
    }

    /** @param  array{title: string, text?: string, url?: string, tone?: string, fields?: array<string, string>, data?: array<string, mixed>}  $message */
    public function send(Site $site, string $event, array $message): void
    {
        $channels = $site->notificationChannels()->where('enabled', true)->get()
            ->filter(fn (NotificationChannel $channel) => $channel->wants($event));

        if ($channels->isEmpty()) {
            return;
        }

        $deliver = function () use ($channels, $site, $event, $message) {
            foreach ($channels as $channel) {
                $this->deliver($channel->setRelation('site', $site), $event, $message);
            }
        };

        app()->runningInConsole() ? $deliver() : app()->terminating($deliver);
    }

    /**
     * Sends one message now and records the outcome on the channel.
     * Returns null on success, or a short description of what went wrong.
     */
    public function deliver(NotificationChannel $channel, string $event, array $message): ?string
    {
        $error = $this->post($channel, $event, $message);

        $channel->forceFill([
            'last_sent_at' => Carbon::now(),
            'last_ok' => $error === null,
            'last_error' => $error === null ? null : mb_substr($error, 0, 500),
        ])->save();

        return $error;
    }

    private function post(NotificationChannel $channel, string $event, array $message): ?string
    {
        $url = (string) $channel->url;

        if (($problem = NotificationChannel::urlProblem($channel->type, $url) ?? $this->monitor->blockedReason($url)) !== null) {
            return $problem;
        }

        $body = json_encode($this->payload($channel, $event, $message), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $headers = ['User-Agent' => config('app.name').'-Webhooks/1.0'];

        if ($channel->type === NotificationChannel::WEBHOOK) {
            $timestamp = (string) time();
            $headers += [
                'X-Webhook-Event' => $event,
                'X-Webhook-Timestamp' => $timestamp,
                'X-Webhook-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, (string) $channel->secret),
            ];
        }

        try {
            $response = Http::withHeaders($headers)
                ->timeout(5)
                ->connectTimeout(3)
                ->withOptions(['allow_redirects' => false])
                ->withBody($body, 'application/json')
                ->post($url);
        } catch (Throwable $e) {
            return str_contains($e->getMessage(), 'timed out') ? 'Timed out' : mb_substr($e->getMessage(), 0, 200);
        }

        return $response->successful() ? null : 'HTTP '.$response->status().' '.mb_substr(trim($response->body()), 0, 150);
    }

    /** @return array<string, mixed> */
    public function payload(NotificationChannel $channel, string $event, array $message): array
    {
        $site = $channel->site;
        $color = self::COLORS[$message['tone'] ?? 'info'] ?? self::COLORS['info'];
        $fields = $message['fields'] ?? [];
        $app = config('app.name');

        return match ($channel->type) {
            NotificationChannel::SLACK => [
                'text' => $message['title'].' · '.$site->domain,
                'attachments' => [[
                    'color' => $color,
                    'title' => $message['title'],
                    'title_link' => $message['url'] ?? null,
                    'text' => $message['text'] ?? '',
                    'fields' => collect($fields)->map(fn ($value, $label) => ['title' => $label, 'value' => (string) $value, 'short' => true])->values()->all(),
                    'footer' => $app.' · '.$site->name,
                    'ts' => time(),
                ]],
            ],
            NotificationChannel::DISCORD => [
                'username' => $app,
                'embeds' => [[
                    'title' => mb_substr($message['title'], 0, 256),
                    'url' => $message['url'] ?? null,
                    'description' => mb_substr($message['text'] ?? '', 0, 2000),
                    'color' => hexdec(ltrim($color, '#')),
                    'fields' => collect($fields)->map(fn ($value, $label) => ['name' => $label, 'value' => mb_substr((string) $value, 0, 1024) ?: '—', 'inline' => true])->values()->all(),
                    'footer' => ['text' => $app.' · '.$site->name],
                    'timestamp' => Carbon::now()->toIso8601String(),
                ]],
            ],
            default => [
                'event' => $event,
                'site' => ['id' => $site->id, 'name' => $site->name, 'domain' => $site->domain],
                'title' => $message['title'],
                'text' => $message['text'] ?? null,
                'url' => $message['url'] ?? null,
                'fields' => (object) $fields,
                'data' => (object) ($message['data'] ?? []),
                'sent_at' => Carbon::now()->toIso8601String(),
            ],
        };
    }
}
