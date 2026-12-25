<?php

declare(strict_types=1);

namespace App\Modules\Assets\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A vehicle's licence disc, roadworthy or insurance runs out soon, or has (Sprint 41B). */
final class PapersNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $paper, public string $vehicle, public ?string $registration, public string $date, public int $days) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        $what = $this->vehicle.($this->registration !== null && ! str_contains($this->vehicle, $this->registration) ? " ({$this->registration})" : '');

        return match (true) {
            $this->days < 0 => "{$this->paper} has run out: {$what}",
            $this->days === 0 => "{$this->paper} runs out today: {$what}",
            default => "{$this->paper} runs out in {$this->days} days: {$what}",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence())
            ->line("The {$this->paper} for {$this->vehicle} ".($this->days < 0 ? 'ran out' : 'runs out')." on {$this->date}.")
            ->line('When it’s renewed, put the new date on the vehicle in Equipment and the reminders stop.'));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Vehicles', 'body' => $this->sentence(), 'data' => ['type' => 'asset']];
    }
}
