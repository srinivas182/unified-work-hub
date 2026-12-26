<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Data;

use Carbon\CarbonImmutable;

/** An email read from raw MIME, before it is stored. */
final readonly class ParsedEmail
{
    /**
     * @param  list<string>  $references
     * @param  list<array{email: string, name: string|null}>  $to
     * @param  list<array{email: string, name: string|null}>  $cc
     * @param  list<array{name: string, mime: string, content: string}>  $attachments
     */
    public function __construct(
        public ?string $messageId,
        public ?string $inReplyTo,
        public array $references,
        public string $fromEmail,
        public ?string $fromName,
        public array $to,
        public array $cc,
        public string $subject,
        public ?string $text,
        public ?string $html,
        public CarbonImmutable $date,
        public array $attachments,
        public bool $automated,
        /** Sprint 54B: our receiving server's SPF, DKIM and DMARC verdicts. */
        public ?string $authResults = null,
        public ?string $replyTo = null,
    ) {}
}
