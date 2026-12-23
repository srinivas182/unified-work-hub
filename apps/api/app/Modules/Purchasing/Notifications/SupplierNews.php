<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A supplier answered an order or wrote about it in the supplier portal (Sprint 23B). */
final class SupplierNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $kind, public string $supplier, public string $number, public ?string $detail, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return match ($this->kind) {
            'accepted' => "{$this->supplier} accepted order {$this->number}",
            'declined' => "{$this->supplier} can’t fill order {$this->number}",
            default => "{$this->supplier} wrote about order {$this->number}",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->sentence());
        if ($this->detail !== null && $this->detail !== '') {
            $mail->line($this->kind === 'message' ? '“'.$this->detail.'”' : $this->detail);
        }

        return $this->branded($mail->action('Open the order', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Purchases', 'body' => $this->sentence(), 'data' => ['type' => 'purchase', 'url' => $this->url]];
    }
}
