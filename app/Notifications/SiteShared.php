<?php

namespace App\Notifications;

use App\Models\Site;
use App\Models\SiteMember;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SiteShared extends Notification
{
    use Queueable;

    public function __construct(public readonly Site $site, public readonly User $sharedBy, public readonly string $role)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $access = $this->role === SiteMember::EDITOR
            ? 'You can view its reports, resolve issues, and change its goals, alerts and settings.'
            : 'You can view its traffic, errors, page speed and uptime.';

        return (new MailMessage)
            ->subject("{$this->sharedBy->name} shared {$this->site->name} with you")
            ->greeting("You now have access to {$this->site->name}")
            ->line("{$this->sharedBy->name} added you to {$this->site->domain} as ".($this->role === SiteMember::EDITOR ? 'an editor' : 'a viewer').'.')
            ->line($access)
            ->action('Open '.$this->site->name, route('sites.show', $this->site));
    }
}
