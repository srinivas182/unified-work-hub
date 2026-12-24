<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the workspace's admins that someone asked for their data to be deleted (Sprint 31D). */
final class DataDeletionRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $personName, public string $dueOn, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("{$this->personName} asked for their data to be deleted")
            ->line("{$this->personName} asked for the personal data your workspace holds about them to be deleted.")
            ->line("The law gives you a reasonable time to answer; we show it as {$this->dueOn}. Records you must keep, like staff records, stay and the person is told why.")
            ->action('Look at the request', $this->url);
    }
}
