<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ConfirmSignUp extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $url, private readonly string $code) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your email to finish setting up')
            ->line('Thanks for signing up for Unified Work Hub. Confirm your email address to create your workspace.')
            ->action('Confirm my email', $this->url)
            ->line("Or type this code in the app: **{$this->code}**")
            ->line('The link and code work for 24 hours. If you didn’t sign up, you can ignore this email.');
    }
}
