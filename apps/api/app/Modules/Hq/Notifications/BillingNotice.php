<?php

declare(strict_types=1);

namespace App\Modules\Hq\Notifications;

use App\Modules\Hq\Services\Billing\Prices;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emails about paying for the package (Sprint 29C): the paid invoice (PDF
 * attached), a failed charge with when we'll try again and how to fix it in
 * one tap, and when a package ends. Calm; work is always kept.
 */
final class BillingNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  'paid'|'failed'|'ended'|'ended-unpaid'|'cancelled'  $kind */
    public function __construct(
        public string $kind,
        public string $billingUrl,
        public string $number = '',
        public int $totalMinor = 0,
        public ?string $nextTry = null,
        public bool $offerDebitOrder = false,
        public ?string $detail = null,
        public ?string $pdf = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function subject(): string
    {
        return match ($this->kind) {
            'paid' => "Invoice {$this->number}: paid, thank you",
            'failed' => 'We couldn’t take this month’s payment',
            'ended-unpaid' => 'Your package has changed: your work is safe',
            'cancelled' => 'Your package has ended',
            default => 'Your paid package has ended: your work is safe',
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject());
        if ($this->kind === 'paid') {
            return $mail->line('We received '.Prices::money($this->totalMinor).'. Your invoice is attached.')
                ->attachData((string) $this->pdf, "{$this->number}.pdf", ['mime' => 'application/pdf']);
        }
        if ($this->kind === 'failed') {
            $mail->line('Invoice '.$this->number.' for '.Prices::money($this->totalMinor).' didn’t go through'.($this->detail !== null ? ': '.rtrim($this->detail, '.').'.' : '.'))
                ->line($this->nextTry !== null ? 'We’ll try again on '.date('j F', (int) strtotime($this->nextTry)).'. Nothing changes in your hub meanwhile.' : 'That was our last try.')
                ->action('Pay with another card', $this->billingUrl.'?pay=card');
            if ($this->offerDebitOrder) {
                $mail->line('Cards expire and get blocked; a debit order doesn’t. [Switch to a debit order]('.$this->billingUrl.'?pay=debit_order).');
            }

            return $mail;
        }

        if ($this->kind === 'cancelled') {
            return $mail->line('Your package has ended. Your work is still there for now, and you can sign in to take copies of anything you want to keep.')
                ->line('We’ll email you before anything is deleted. Choose a package any time to carry on.')
                ->action('Choose a package', $this->billingUrl);
        }

        return $mail->line($this->kind === 'ended-unpaid'
            ? 'We couldn’t take payment, so your workspace has moved to '.($this->detail ?? 'the free package').'. Everything you added is still there.'
            : 'Your paid package has ended as you asked. You’re now on '.($this->detail ?? 'the free package').', and everything you added is still there.')
            ->action('Choose a package', $this->billingUrl);
    }
}
