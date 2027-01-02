<?php

declare(strict_types=1);

namespace App\Modules\Billing\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A client paid an invoice online (Sprint 22D). No client name on the lock screen. */
final class InvoicePaid extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $number, public string $amount, public bool $inFull, public string $url, public ?string $overpaid = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject("{$this->amount} paid on invoice {$this->number}")
            ->line($this->inFull ? 'The invoice is now paid in full.' : 'Part of the invoice is still to be paid.');
        if ($this->overpaid !== null) {
            // Two payments for one invoice (R1): nothing is lost, but someone must decide.
            $mail->line("The client has now paid {$this->overpaid} more than was owed. Refund it through the payment provider and make a credit note, or keep it as credit for their next invoice.");
        }

        return $this->branded($mail->action('Open the invoice', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Payments', 'body' => "{$this->amount} paid on invoice {$this->number}", 'data' => ['type' => 'invoice', 'url' => $this->url]];
    }
}
