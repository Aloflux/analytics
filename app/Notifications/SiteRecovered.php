<?php

namespace App\Notifications;

use App\Models\Site;
use App\Models\UptimeIncident;
use Carbon\CarbonInterval;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SiteRecovered extends Notification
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
        $downFor = CarbonInterval::seconds($this->incident->durationSeconds())->cascade()->forHumans(['short' => true, 'parts' => 2]);

        return (new MailMessage)
            ->success()
            ->subject("✅ {$this->site->domain} is back up")
            ->greeting("{$this->site->name} is back up")
            ->line("{$this->site->uptimeTarget()} is responding again after {$downFor} of downtime.")
            ->line("Cause: {$this->incident->cause}")
            ->action('View uptime', route('sites.uptime', $this->site));
    }
}
