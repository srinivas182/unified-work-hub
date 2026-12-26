<?php

declare(strict_types=1);

namespace App\Modules\Hq\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A high or critical security alert, to HQ's security people (Sprint 54D). */
final class SecurityAlertMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $severity, public string $summary, public string $cell, public string $kind) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(($this->severity === 'critical' ? '[Critical] ' : '[Security] ').$this->summary)
            ->line("{$this->summary} ({$this->kind}, {$this->cell}).")
            ->line('Open HQ → Security alerts to see the details and mark it as looked at. If it looks like an attack, follow the security compromise runbook.')
            ->action('Open Security alerts', 'https://hq.'.config('uwh.platform_domain').'/security-alerts');
    }
}
