<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

/** An email that arrived at an address another module owns (e.g. a company's supplier invoice address), already read from raw MIME. */
final readonly class InboundEmail
{
    /**
     * @param  list<string>  $references
     * @param  list<array{name: string, mime: string, content: string}>  $attachments
     */
    public function __construct(
        public ?string $messageId,
        public ?string $inReplyTo,
        public array $references,
        public string $fromEmail,
        public ?string $fromName,
        public string $subject,
        public ?string $text,
        public array $attachments,
        public bool $automated,
    ) {}
}
