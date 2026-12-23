<?php

declare(strict_types=1);

namespace App\Modules\Desk\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A client wrote on their ticket, or rated it "not good" (Sprint 25B). */
final class TicketNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public bool $unhappy, public string $client, public string $reference, public string $title, public string $text, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return $this->unhappy ? "{$this->client} wasn’t happy with {$this->reference}" : "{$this->client} wrote on {$this->reference}";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence())->line("{$this->reference} {$this->title}")->line($this->text)->action('Open the ticket', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Service desk', 'body' => $this->sentence(), 'data' => ['type' => 'ticket', 'url' => $this->url]];
    }
}
