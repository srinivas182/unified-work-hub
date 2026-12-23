<?php

declare(strict_types=1);

namespace App\Modules\Property\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The owner is asked to approve a repair over their limit, with one tap (Sprint 28A). */
final class OwnerApprovalAsked extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $agency, public string $unit, public string $job, public string $amount, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("Approve a repair at {$this->unit}: {$this->amount}")
            ->greeting('Hello')
            ->line("{$this->agency} has a quote of {$this->amount} for “{$this->job}” at {$this->unit}. It’s over the amount you let us approve on your behalf.")
            ->action('Approve or decline', $this->url)
            ->line('You don’t need an account; the link is only for you.');
    }
}
