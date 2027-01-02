<?php

declare(strict_types=1);

namespace App\Modules\Billing\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A payment provider reported a different amount than the invoice asked for
 * (R1): nothing was recorded, so someone checks it with the provider and
 * records what really arrived.
 */
final class PaymentNeedsCheck extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $number, public string $asked, public string $reported, public string $provider, public string $providerReference, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)
            ->subject("Check a payment on invoice {$this->number}")
            ->line("We asked for {$this->asked}, but ".ucfirst($this->provider)." says {$this->reported} was paid. Nothing was recorded on the invoice yet.")
            ->line('Look up payment '.($this->providerReference !== '' ? $this->providerReference : 'for this invoice')." in your {$this->provider} account, then record what really arrived on the invoice.")
            ->action('Open the invoice', $this->url));
    }
}
