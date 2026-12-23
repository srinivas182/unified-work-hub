<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

/** Replies to the client a job came from (its email or WhatsApp conversation), for automations. */
interface ClientMessages
{
    /**
     * @return string sent | no_conversation | window_closed | failed
     */
    public function tellJobClient(string $jobId, string $text): string;

    /**
     * One message on a conversation linked to a job, for showing it on the job's ticket (Sprint 26-0).
     * Null when it isn't on a conversation linked to that job.
     *
     * @return array{direction: string, author: string, body: string, channel: string}|null
     */
    public function jobMessage(string $jobId, string $messageId): ?array;

    /**
     * The text and number of an incoming WhatsApp (Sprint 26B), so another module can answer a staff member's
     * short command (like "leave"). Null for anything else.
     *
     * @return array{phone: string, body: string}|null
     */
    public function inboundWhatsApp(string $messageId): ?array;
}
