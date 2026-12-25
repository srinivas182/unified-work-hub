<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A booking for a staff member: new, moved or cancelled (Sprint 43A). */
final class BookingNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $kind, public string $service, public string $client, public string $when) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['push', 'mail'];
    }

    public function sentence(): string
    {
        return match ($this->kind) {
            'moved' => "Booking moved: {$this->service} with {$this->client}, now {$this->when}",
            'cancelled' => "Booking cancelled: {$this->service} with {$this->client}, {$this->when}",
            default => "New booking: {$this->service} with {$this->client}, {$this->when}",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence())->line($this->sentence().'.')->line('It’s on your calendar.'));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Bookings', 'body' => $this->sentence(), 'data' => ['type' => 'booking']];
    }
}
