<?php

declare(strict_types=1);

namespace App\Support\Mail;

use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * Business paper to a client or supplier: a quote, invoice, payment reminder
 * or purchase order. A short note, the button to open it, and the PDF when
 * there is one. Sent through the company's own email connection when it has one.
 */
final class DocumentEmail extends Mailable
{
    /**
     * @param  string  $noun  "quote", "invoice" or "purchase order"
     * @param  list<string>  $lines  plain sentences after the greeting
     * @param  array{address: string, name: string|null}|null  $sender  the company's own sending address, when it set one
     */
    public function __construct(
        public string $noun,
        public string $subjectLine,
        public string $companyName,
        public string $number,
        public string $clientName,
        public array $lines,
        public ?string $message,
        public ?string $buttonLabel,
        public ?string $url,
        public string $color,
        public ?string $pdf,
        public ?array $sender = null,
        public ?string $replyAddress = null,
        public ?string $threadMessageId = null,
        /** @var list<array{label: string, url: string}> one-tap choices shown as buttons in a row (e.g. a rating) */
        public array $actions = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: $this->sender !== null ? new Address($this->sender['address'], $this->sender['name'] ?? $this->companyName) : null,
            replyTo: $this->replyAddress !== null ? [new Address($this->replyAddress)] : [],
            subject: $this->subjectLine,
        );
    }

    /** Our own Message-ID, so replies can be matched to the thread they answer. */
    public function headers(): Headers
    {
        return new Headers(messageId: $this->threadMessageId);
    }

    public function content(): Content
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $note = $this->message !== null && trim($this->message) !== '' ? '<p>'.nl2br($e(mb_substr(trim($this->message), 0, 2000)), false).'</p>' : '';
        $body = implode('', array_map(fn (string $l): string => '<p>'.$e($l).'</p>', $this->lines));

        return new Content(htmlString: '<div style="font-family:Arial,sans-serif;font-size:15px;color:#1a1a1a;max-width:560px">'
            .'<p>Hi '.$e($this->clientName).',</p>'.$body.$note
            .($this->url !== null && $this->buttonLabel !== null ? '<p><a href="'.$e($this->url).'" style="display:inline-block;background:'.$e($this->color).';color:#fff;padding:12px 20px;border-radius:6px;text-decoration:none;font-weight:bold">'.$e($this->buttonLabel).'</a></p>' : '')
            .($this->actions !== [] ? '<p>'.implode(' ', array_map(fn (array $a): string => '<a href="'.$e($a['url']).'" style="display:inline-block;margin:0 6px 6px 0;border:2px solid '.$e($this->color).';color:'.$e($this->color).';padding:10px 16px;border-radius:6px;text-decoration:none;font-weight:bold">'.$e($a['label']).'</a>', $this->actions)).'</p>' : '')
            .($this->pdf !== null ? '<p style="color:#555">The PDF is attached too.</p>' : '')
            .'<p>Thanks,<br>'.$e($this->companyName).'</p></div>');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        if ($this->pdf === null) {
            return [];
        }
        $pdf = $this->pdf;

        return [Attachment::fromData(fn (): string => $pdf, ucfirst($this->noun)." {$this->number}.pdf")->withMime('application/pdf')];
    }
}
