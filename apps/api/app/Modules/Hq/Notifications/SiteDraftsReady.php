<?php

declare(strict_types=1);

namespace App\Modules\Hq\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The morning's AI drafts are waiting for review (Sprint 55D). */
final class SiteDraftsReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $made, public int $waiting) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->made} new website drafts to review")
            ->line("The content engine drafted {$this->made} new pages and posts this morning. {$this->waiting} are waiting for review.")
            ->line('Check the facts, add an example from your own work, then approve, or choose “Don’t use” with a note so the next drafts get better.')
            ->action('Review drafts', 'https://hq.'.config('uwh.platform_domain').'/website');
    }
}
