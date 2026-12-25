<?php

declare(strict_types=1);

namespace App\Modules\Hq\Notifications;

use App\Modules\Hq\Services\Billing\Prices;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Partner programme emails (Sprint 46A): a partner's sign-in link, a
 * partner's invitation to their customer, and "you've been credited".
 */
final class PartnerMail extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param 'sign-in'|'invite'|'credited' $kind */
    public function __construct(
        public string $kind,
        public string $url,
        public string $partnerName = '',
        public string $customerName = '',
        public int $amountMinor = 0,
        public ?string $note = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return match ($this->kind) {
            'sign-in' => (new MailMessage)->subject('Your sign-in link for the partner portal')
                ->line('Use this link to sign in to the Unified Work Hub partner portal. It works once, for 15 minutes.')
                ->action('Sign in', $this->url)
                ->line('If you didn’t ask for it, you can ignore this email.'),
            'invite' => (new MailMessage)->subject("{$this->partnerName} set up Unified Work Hub for {$this->customerName}")
                ->line("{$this->partnerName} invited you to Unified Work Hub: jobs, WhatsApp and email, approvals and invoices in one place.")
                ->line($this->note !== null && $this->note !== '' ? "Their note: “{$this->note}”" : 'Your free trial starts when you sign up. No card needed.')
                ->action('Start your free trial', $this->url),
            default => (new MailMessage)->subject('You earned '.Prices::money($this->amountMinor).' from '.$this->customerName)
                ->line("{$this->customerName} paid their Unified Work Hub invoice, so we added ".Prices::money($this->amountMinor).' to your partner balance.')
                ->action('See your statement', $this->url),
        };
    }
}
