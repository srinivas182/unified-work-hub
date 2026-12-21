<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ResetPassword extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(private readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)
            ->subject('Reset your password')
            ->line('We got a request to reset the password for your account.')
            ->action('Choose a new password', $this->url)
            ->line('The link works for 60 minutes. If you didn’t ask for this, you can ignore this email.'));
    }
}
