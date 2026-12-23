<?php

declare(strict_types=1);

namespace App\Modules\Clients\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Asks a client (by email) for documents through their private link (Sprint 27A). */
final class DocumentsRequested extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    /** @param list<string> $items */
    public function __construct(public string $company, public array $items, public string $url, public bool $again = false, public ?string $note = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject($this->again ? "{$this->company}: please send an updated document" : "{$this->company}: documents we need from you")
            ->line($this->again ? 'A document you sent us has run out, so the law asks us for a current one:' : 'To work with you, the law (FICA) asks us to keep these on file:');
        foreach ($this->items as $item) {
            $m->line('• '.$item);
        }
        if ($this->note !== null && $this->note !== '') {
            $m->line('“'.$this->note.'”');
        }

        return $this->branded($m->line('Take a photo or upload a PDF on the page below. It takes a minute; no account needed.')
            ->action('Send your documents', $this->url)
            ->line('The link is private to you and works for 30 days.'));
    }
}
