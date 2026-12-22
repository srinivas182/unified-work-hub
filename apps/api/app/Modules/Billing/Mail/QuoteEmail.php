<?php

declare(strict_types=1);

namespace App\Modules\Billing\Mail;

use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A quote to a client (Sprint 22B): a short note, the button to open and
 * accept it, and the PDF attached. Sent through the company's own email
 * connection when it has one.
 */
final class QuoteEmail extends Mailable
{
    /** @param array{address: string, name: string|null}|null $sender the company's own sending address, when it set one */
    public function __construct(
        public string $companyName,
        public string $number,
        public string $clientName,
        public string $total,
        public ?string $message,
        public string $url,
        public string $color,
        public string $pdf,
        public ?array $sender = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: $this->sender !== null ? new Address($this->sender['address'], $this->sender['name'] ?? $this->companyName) : null,
            subject: "Quote {$this->number} from {$this->companyName}",
        );
    }

    public function content(): Content
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $note = $this->message !== null && trim($this->message) !== '' ? '<p>'.nl2br($e(mb_substr(trim($this->message), 0, 2000)), false).'</p>' : '';

        return new Content(htmlString: '<div style="font-family:Arial,sans-serif;font-size:15px;color:#1a1a1a;max-width:560px">'
            .'<p>Hi '.$e($this->clientName).',</p>'
            .'<p>'.$e($this->companyName).' sent you quote <b>'.$e($this->number).'</b> for <b>'.$e($this->total).'</b>.</p>'.$note
            .'<p><a href="'.$e($this->url).'" style="display:inline-block;background:'.$e($this->color).';color:#fff;padding:12px 20px;border-radius:6px;text-decoration:none;font-weight:bold">Open the quote</a></p>'
            .'<p style="color:#555">You can accept it or ask for changes there. The PDF is attached too.</p>'
            .'<p>Thanks,<br>'.$e($this->companyName).'</p></div>');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn (): string => $this->pdf, "Quote {$this->number}.pdf")->withMime('application/pdf')];
    }
}
