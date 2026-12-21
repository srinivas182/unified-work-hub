<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class YourWorkspaces extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $hosts */
    public function __construct(private readonly array $hosts) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $scheme = (string) config('uwh.web.scheme', 'https');
        $mail = (new MailMessage)
            ->subject('Your workspaces')
            ->line('Here are the workspaces your email address belongs to. Open one to sign in.');

        foreach ($this->hosts as $host) {
            $mail->line("{$scheme}://{$host}");
        }

        return $mail->line('If you didn’t ask for this, you can ignore this email.');
    }
}
