<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** News for the person who asked to buy something: approved, declined, ordered, arrived (Sprint 23A). */
final class PurchaseNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $kind, public string $number, public string $title, public ?string $orderNumber, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return match ($this->kind) {
            'approved' => "Approved: {$this->title}",
            'declined' => "Not approved: {$this->title}",
            'ordered' => "Ordered: {$this->title}".($this->orderNumber !== null ? " ({$this->orderNumber})" : ''),
            'arrived' => "Arrived: {$this->title}",
            default => "Arrived in part: {$this->title}",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $line = match ($this->kind) {
            'approved' => 'Your request was approved. A buyer will order it.',
            'declined' => 'Your request wasn’t approved. Open it to see why, change it and ask again.',
            'ordered' => 'Your request has been ordered from the supplier.',
            'arrived' => 'Everything you asked for has arrived.',
            default => 'Some of what you asked for has arrived. The rest is still coming.',
        };

        return $this->branded((new MailMessage)->subject($this->sentence()." ({$this->number})")->line($line)->action('Open the request', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Purchases', 'body' => $this->sentence(), 'data' => ['type' => 'purchase', 'url' => $this->url]];
    }
}
