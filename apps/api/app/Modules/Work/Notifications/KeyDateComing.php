<?php

declare(strict_types=1);

namespace App\Modules\Work\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A key date on a job is coming up (Sprint 27A). */
final class KeyDateComing extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $label, public string $reference, public string $title, public string $when, public int $days, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        $in = match ($this->days) {
            0 => 'today',
            1 => 'tomorrow',
            default => "in {$this->days} days",
        };

        return "{$this->label} is {$in} ({$this->when}): {$this->reference} {$this->title}";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence()))
            ->line($this->sentence().'.')
            ->line('Mark it done on the job once it’s handled, and the reminders stop.')
            ->action('Open the job', $this->url);
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Key date', 'body' => $this->sentence(), 'data' => ['type' => 'key-date', 'url' => $this->url]];
    }
}
