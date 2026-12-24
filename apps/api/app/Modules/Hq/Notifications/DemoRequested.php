<?php

declare(strict_types=1);

namespace App\Modules\Hq\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells sales a demo was booked on the website; the details stay in HQ (Sprint 30E). */
final class DemoRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $name, public ?string $company, public string $day, public string $part) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('New demo booked: '.($this->company ?? $this->name))
            ->line("{$this->name}".($this->company !== null ? " from {$this->company}" : '')." booked a demo for {$this->day}, {$this->part}.")
            ->line('Confirm the exact time within one working day. Contact details are in HQ → Demo requests.');
    }
}
