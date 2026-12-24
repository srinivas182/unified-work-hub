<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the owners their workspace is read-only for now, or back to normal (Sprint 31C). */
final class WorkspaceQuarantineNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public bool $quarantined, public ?string $message, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if (! $this->quarantined) {
            return (new MailMessage)->subject('Your workspace is back to normal')
                ->line('Our check is done and your workspace works as usual again. Messages that waited while it was read-only are being sent now.')
                ->action('Open your workspace', $this->url);
        }
        $mail = (new MailMessage)->subject('Your workspace is read-only for now')
            ->line('Our team is checking something on your workspace, so for now nobody can change anything in it and no messages go out. Nothing has been deleted.')
            ->line('You and your team can still sign in, see and download your work. Messages from your customers keep arriving, and replies wait until this is over.');
        if ($this->message !== null && trim($this->message) !== '') {
            $mail->line('From our team: '.trim($this->message));
        }

        return $mail->line('Reply to this email or WhatsApp us if you have questions.')->action('Open your workspace', $this->url);
    }
}
