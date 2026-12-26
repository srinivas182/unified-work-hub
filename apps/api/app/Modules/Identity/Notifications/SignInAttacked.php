<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Someone kept trying wrong passwords on this account (Sprint 54A, ADR-0150). */
final class SignInAttacked extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)
            ->subject('Someone tried to sign in to your account')
            ->line('There were many wrong passwords for your account in the last few minutes, so we paused sign-in from other devices for a short while.')
            ->line('Your devices you’ve signed in on before still work.')
            ->line('If it wasn’t you, nothing has been opened. To be safe, use a password you don’t use anywhere else and turn on two-step sign-in.'));
    }
}
