<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Confirms the email that keeps a demo hub (Sprint 30A). */
final class ConfirmKeepHub extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your email to keep your hub')
            ->line('Confirm this address and your hub is yours: everything you set up stays.')
            ->action('Keep my hub', $this->url)
            ->line('The link works for 24 hours. If this wasn’t you, ignore this email and nothing changes.');
    }
}
