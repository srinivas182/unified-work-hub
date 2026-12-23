<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A supplier asked to connect their system (Sprint 24D). */
final class ConnectionNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $supplier, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return "{$this->supplier} wants to connect their system";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence())
            ->line("{$this->supplier} asked to receive your orders in their own system and send answers and invoices back. Nothing happens until you approve.")
            ->action('Review the request', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Supplier connection', 'body' => $this->sentence(), 'data' => ['type' => 'supplier_connection', 'url' => $this->url]];
    }
}
