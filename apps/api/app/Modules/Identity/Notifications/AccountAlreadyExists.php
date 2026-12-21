<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent instead of a sign-up confirmation when the email address already has
 * an account, so the sign-up page never reveals which addresses are registered.
 */
final class AccountAlreadyExists extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $workspaceUrls */
    public function __construct(private readonly array $workspaceUrls) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('You already have an account')
            ->line('Someone tried to sign up with this email address, but it already has an account.');

        foreach ($this->workspaceUrls as $url) {
            $mail->line("Sign in at: {$url}");
        }

        return $mail->line('If this wasn’t you, you can ignore this email. Your account hasn’t changed.');
    }
}
