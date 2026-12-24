<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "We'll see you then": sent to the visitor who booked a demo (Sprint 30E). */
final class DemoBooked extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $name, public string $when) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Your Unified Work Hub demo')
            ->greeting("Hi {$this->name},")
            ->line("Thanks for booking a demo for {$this->when}. We’ll confirm the exact time by email or WhatsApp within one working day.")
            ->line('It takes about 20 minutes. Bring a real example of how work reaches you today, and we’ll set it up live.');
    }
}
