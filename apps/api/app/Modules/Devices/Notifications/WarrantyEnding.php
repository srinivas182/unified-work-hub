<?php

declare(strict_types=1);

namespace App\Modules\Devices\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A client device's warranty is ending: a good time to offer a replacement or an extension (Sprint 28C). */
final class WarrantyEnding extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $device, public string $client, public string $when, public int $days) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return "The warranty on {$this->client}’s {$this->device} ends ".($this->days === 0 ? 'today' : "in {$this->days} days")." ({$this->when})";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence()))->line($this->sentence().'.')
            ->line('A good time to offer the client a replacement or an extended warranty.');
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Warranty', 'body' => $this->sentence(), 'data' => ['type' => 'warranty']];
    }
}
