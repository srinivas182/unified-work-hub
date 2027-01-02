<?php

declare(strict_types=1);

namespace App\Modules\Billing\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * News about a repeating invoice for the person who set it up (Batch C,
 * ADR-0171): a draft is ready to check, it couldn't be finished or emailed,
 * or the repeat paused itself. No amounts on the lock screen.
 */
final class RepeatInvoiceNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    /** @param  string  $kind  draft | left_draft | not_sent | paused */
    public function __construct(public string $kind, public string $who, public string $url, public ?string $detail = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return match ($this->kind) {
            'draft' => "This month’s invoice for {$this->who} is ready for you to check",
            'left_draft' => "The repeat invoice for {$this->who} needs you before it can go out",
            'not_sent' => "The repeat invoice for {$this->who} is made, but the email didn’t go",
            default => "The repeat invoice for {$this->who} is paused",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject($this->sentence());
        $m->line(match ($this->kind) {
            'draft' => 'You asked to check each one first. Look it over, then finish it and send it.',
            'left_draft' => 'It was saved as a draft instead of being finished.',
            'not_sent' => 'The invoice has its number. Send it from the invoice page.',
            default => 'Nothing more will be made until someone resumes it.',
        });
        if ($this->detail !== null && $this->detail !== '') {
            $m->line($this->detail);
        }

        return $this->branded($m->action($this->kind === 'paused' ? 'Open repeating invoices' : 'Open the invoice', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Invoices', 'body' => $this->sentence(), 'data' => ['type' => 'invoice', 'url' => $this->url]];
    }
}
