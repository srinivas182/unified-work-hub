<?php

declare(strict_types=1);

namespace App\Modules\Hq\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The two emails before a cancelled workspace is deleted (Sprint 53I,
 * ADR-0149): about 30 days before, and 7 days before. Plain: the date, how
 * to keep it (choose a package), and to take what they need first.
 */
final class DataDeletionNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param 'first'|'final' $which */
    public function __construct(public string $which, public string $workspace, public string $deletesOn, public string $planUrl) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function subject(): string
    {
        $date = date('j F Y', (int) strtotime($this->deletesOn));

        return $this->which === 'final'
            ? "Last reminder: {$this->workspace} will be deleted on {$date}"
            : "{$this->workspace} will be deleted on {$date}";
    }

    public function toMail(object $notifiable): MailMessage
    {
        $date = date('j F Y', (int) strtotime($this->deletesOn));

        return (new MailMessage)->subject($this->subject())
            ->line("Your Unified Work Hub package was cancelled, so on {$date} we’ll delete {$this->workspace}: its jobs, messages, clients, files and everyone’s sign-ins there. This can’t be undone.")
            ->line('Until then you can still sign in and take copies of anything you want to keep. Each person can download their own data under Your preferences → Your data.')
            ->line('Want to keep it? Choose a package before that date and nothing is deleted.')
            ->action('Choose a package', $this->planUrl)
            ->line('We keep your invoices, because the law asks us to.');
    }
}
