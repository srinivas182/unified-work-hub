<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Data\ParsedEmail;
use Carbon\CarbonImmutable;
use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\Header\DateHeader;
use ZBateson\MailMimeParser\Header\IdHeader;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\MailMimeParser;

/**
 * Reads raw MIME (RFC 5322) into a ParsedEmail. Every mailbox kind feeds the
 * same parser: forwarding addresses get raw MIME from the edge, and Microsoft
 * and Google are asked for the raw message too, so threading and cleaning
 * work the same way everywhere.
 */
final class MailParser
{
    private const MAX_TEXT = 1_000_000;

    public function parse(string $raw): ParsedEmail
    {
        $message = (new MailMimeParser)->parse($raw, false);

        $from = $this->addresses($message, 'From')[0] ?? ['email' => '', 'name' => null];
        $date = $message->getHeader('Date');
        $sentAt = $date instanceof DateHeader && $date->getDateTimeImmutable() !== null
            ? CarbonImmutable::instance($date->getDateTimeImmutable())->utc()
            : CarbonImmutable::now();
        if ($sentAt->isFuture()) {
            $sentAt = CarbonImmutable::now(); // a wrong clock must not pin a thread to the top
        }

        $attachments = [];
        foreach ($message->getAllAttachmentParts() as $part) {
            $content = $part->getBinaryContentStream()?->getContents();
            if ($content === null || $content === '') {
                continue;
            }
            $attachments[] = [
                'name' => $this->fileName($part->getFilename()),
                'mime' => strtolower($part->getContentType('application/octet-stream')),
                'content' => $content,
            ];
        }

        $auto = strtolower((string) $message->getHeaderValue('Auto-Submitted', 'no'));
        $precedence = strtolower((string) $message->getHeaderValue('Precedence', ''));

        return new ParsedEmail(
            messageId: $this->id($message, 'Message-ID'),
            inReplyTo: $this->id($message, 'In-Reply-To'),
            references: $this->ids($message, 'References'),
            fromEmail: mb_substr(strtolower($from['email']), 0, 254),
            fromName: $from['name'] !== null ? mb_substr($from['name'], 0, 120) : null,
            to: $this->addresses($message, 'To'),
            cc: $this->addresses($message, 'Cc'),
            subject: mb_substr(trim((string) $message->getHeaderValue('Subject', '')), 0, 300),
            text: $this->cap($message->getTextContent()),
            html: $this->cap($message->getHtmlContent()),
            date: $sentAt,
            attachments: $attachments,
            automated: $auto !== 'no' || in_array($precedence, ['bulk', 'auto_reply', 'junk', 'list'], true),
            // The top one is added by the server that received it for us; lower ones could be forged.
            // Cloudflare Email Routing records its checks as ARC-Authentication-Results.
            authResults: ($auth = $message->getHeader('Authentication-Results') ?? $message->getHeader('ARC-Authentication-Results')) !== null
                ? mb_substr($auth->getRawValue(), 0, 2000) : null,
            replyTo: $this->addresses($message, 'Reply-To')[0]['email'] ?? null,
        );
    }

    /** @return list<array{email: string, name: string|null}> */
    private function addresses(IMessage $message, string $header): array
    {
        $value = $message->getHeader($header);
        if (! $value instanceof AddressHeader) {
            return [];
        }
        $list = [];
        foreach ($value->getAddresses() as $address) {
            $email = $address->getEmail();
            if (! str_contains($email, '@')) {
                continue;
            }
            $name = trim((string) $address->getName());
            $list[] = ['email' => strtolower($email), 'name' => $name !== '' ? $name : null];
        }

        return array_slice($list, 0, 50);
    }

    private function id(IMessage $message, string $header): ?string
    {
        return $this->ids($message, $header)[0] ?? null;
    }

    /** @return list<string> */
    private function ids(IMessage $message, string $header): array
    {
        $value = $message->getHeader($header);
        if (! $value instanceof IdHeader) {
            return [];
        }

        return array_values(array_slice(array_filter(
            array_map(fn (string $id): string => mb_substr(trim($id, '<> '), 0, 290), $value->getIds()),
            fn (string $id): bool => $id !== '',
        ), -30));
    }

    private function cap(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = mb_scrub($value, 'UTF-8');

        return strlen($value) > self::MAX_TEXT ? mb_strcut($value, 0, self::MAX_TEXT) : $value;
    }

    private function fileName(?string $name): string
    {
        $name = trim(str_replace(['/', '\\', "\0"], '-', (string) $name));

        return $name !== '' ? mb_substr($name, 0, 200) : 'attachment';
    }
}
