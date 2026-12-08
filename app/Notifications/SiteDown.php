<?php

namespace App\Notifications;

use App\Models\Site;
use App\Models\UptimeIncident;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SiteDown extends Notification
{
    use Queueable;

    public function __construct(public readonly Site $site, public readonly UptimeIncident $incident)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->error()
            ->subject("🔴 {$this->site->domain} is down")
            ->greeting("{$this->site->name} is down")
            ->line("We couldn’t reach {$this->site->uptimeTarget()}.")
            ->line("Reason: {$this->incident->cause}")
            ->line('Detected at '.$this->incident->started_at->timezone($this->site->timezone)->format('M j, Y H:i T').'.')
            ->action('View uptime', route('sites.uptime', $this->site))
            ->line('We’ll email you again when it recovers.');
    }
}
