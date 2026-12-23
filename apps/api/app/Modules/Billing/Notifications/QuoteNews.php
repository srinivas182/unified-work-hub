<?php

declare(strict_types=1);

namespace App\Modules\Billing\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Something happened to a quote you wrote: approved, sent back, opened, accepted, declined, or "call me" (Sprint 22B). */
final class QuoteNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    private const LINES = [
        'approved' => ['Quote %s was approved', 'It’s ready to send.'],
        'changes_requested' => ['Quote %s needs changes', 'The approver sent it back. Change it and send it for approval again.'],
        'viewed' => ['%2$s opened quote %1$s', 'Now is a good time to follow up.'],
        'accepted' => ['%2$s accepted quote %1$s', 'Time to plan the work and send the invoice.'],
        'declined' => ['%2$s declined quote %1$s', 'Their reason is on the quote.'],
        'call_me' => ['%2$s asked you to call about quote %1$s', 'They pressed “Call me” on WhatsApp.'],
        'question' => ['%2$s asked a question about quote %1$s', 'Answer it on the quote; they get your answer by email.'],
    ];

    public function __construct(public string $kind, public string $number, public string $clientName, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->kind === 'viewed' ? ['push'] : ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$subject, $line] = self::LINES[$this->kind] ?? ['Quote %s changed', ''];

        return $this->branded((new MailMessage)
            ->subject(sprintf($subject, $this->number, $this->clientName))
            ->line($line)
            ->action('Open the quote', $this->url));
    }

    /** No client name on the lock screen. */
    public function toPush(object $notifiable): array
    {
        $body = match ($this->kind) {
            'approved' => "Quote {$this->number} was approved",
            'changes_requested' => "Quote {$this->number} needs changes",
            'viewed' => "Quote {$this->number} was opened",
            'accepted' => "Quote {$this->number} was accepted",
            'declined' => "Quote {$this->number} was declined",
            'question' => "A question about quote {$this->number}",
            default => "News on quote {$this->number}",
        };

        return ['title' => 'Quotes', 'body' => $body, 'data' => ['type' => 'quote', 'url' => $this->url]];
    }
}
