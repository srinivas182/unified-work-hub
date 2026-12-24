<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a person what happened to their deletion request (Sprint 31D).
 *
 * Sent to the address captured before the account was blanked, so it still arrives.
 */
final class DataRequestAnswered extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $kept */
    public function __construct(public bool $deleted, public string $workspace, public array $kept, public ?string $reason) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if (! $this->deleted) {
            return (new MailMessage)->subject('About your request to delete your data')
                ->line("{$this->workspace} looked at your request and can’t delete your data yet.")
                ->line('Their reason: '.($this->reason ?? 'not given'))
                ->line('If you don’t agree, you can complain to the Information Regulator at inforegulator.org.za.');
        }
        $mail = (new MailMessage)->subject('Your data has been deleted')
            ->line("{$this->workspace} deleted the personal data it held about you.");
        foreach ($this->kept as $line) {
            $mail->line('Kept: '.$line);
        }

        return $mail->line('This is the last email you will get from this workspace.');
    }
}
