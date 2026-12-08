<?php

namespace App\Notifications;

use App\Models\AlertRule;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AlertStateChanged extends Notification
{
    use Queueable;

    public function __construct(public readonly AlertRule $rule, public readonly bool $firing)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = $this->rule->site;
        $mail = (new MailMessage)
            ->subject(($this->firing ? '🔔 Alert firing: ' : '✅ Alert resolved: ').$this->rule->name.' · '.$site->domain)
            ->greeting($this->firing ? 'Alert firing' : 'Alert resolved')
            ->line("**{$this->rule->name}** on {$site->name}")
            ->line('Condition: '.$this->rule->condition())
            ->line('Current value: '.$this->rule->format($this->rule->last_value))
            ->action('View alerts', route('sites.alerts', $site));

        return $this->firing ? $mail->error() : $mail->success();
    }
}
