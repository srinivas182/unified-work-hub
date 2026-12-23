<?php

declare(strict_types=1);

namespace App\Modules\Property\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A repair moved on: quoted, approved or declined by the owner, fixed (Sprint 28A). */
final class RepairUpdate extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $sentence, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return $this->sentence;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence))->line($this->sentence)->action('Open the work order', $this->url);
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Repair', 'body' => $this->sentence, 'data' => ['type' => 'repair', 'url' => $this->url]];
    }
}
