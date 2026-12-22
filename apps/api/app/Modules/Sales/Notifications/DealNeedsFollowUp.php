<?php

declare(strict_types=1);

namespace App\Modules\Sales\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A deal has sat in its stage as long as the stage's follow-up rule says (Sprint 21C). */
final class DealNeedsFollowUp extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $title, public string $stage, public int $days, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)
            ->subject("Time to follow up: {$this->title}")
            ->line("“{$this->title}” has been in {$this->stage} for {$this->days} days. A quick call or WhatsApp keeps it moving.")
            ->action('Open the sales board', $this->url));
    }

    /** No deal name on the lock screen: it may name a client. */
    public function toPush(object $notifiable): array
    {
        return ['title' => 'Sales', 'body' => 'A deal is waiting for your follow-up', 'data' => ['type' => 'sales', 'url' => $this->url]];
    }
}
