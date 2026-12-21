<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class NewDeviceSignIn extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(private readonly string $deviceLabel, private readonly string $devicesUrl) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)
            ->subject('New sign-in to your account')
            ->line("Your account was just used to sign in on a new device: {$this->deviceLabel}.")
            ->line('If this was you, there’s nothing to do.')
            ->action('Check your devices', $this->devicesUrl)
            ->line('If it wasn’t you, sign that device out and change your password straight away.'));
    }
}
