<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A licence disc, service, roadworthy, driving licence or PrDP is coming up (Sprint 28B-2). */
final class FleetPaperDue extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $what, public string $who, public string $when, public int $days) {}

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

        return "{$this->what} for {$this->who} ".($this->what === 'Service' ? 'is due' : 'expires')." {$in} ({$this->when})";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence()))->line($this->sentence().'.')
            ->line('Once it’s renewed, change the date on the Fleet page and the reminders stop.');
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Fleet', 'body' => $this->sentence(), 'data' => ['type' => 'fleet']];
    }
}
