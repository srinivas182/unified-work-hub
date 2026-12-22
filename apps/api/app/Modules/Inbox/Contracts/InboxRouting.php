<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

/**
 * What request routing needs from the inbox (published interface): the
 * first message of a new conversation, and a way to hand the conversation
 * to the company (or companies) that will do the work.
 */
interface InboxRouting
{
    /**
     * @return array{id: string, channel: string, mailbox_id: string, company_id: string|null, job_id: string|null, subject: string, text: string, contact_name: string|null, contact_email: string|null, contact_phone: string|null}|null
     */
    public function brief(string $conversationId): ?array;

    /**
     * Links the conversation to the job made from it. With $moveTo, the
     * conversation (and its messages) moves from the group's inbox to that
     * company's inbox so its team can reply.
     */
    public function attachJob(string $conversationId, string $jobId, string $jobCompanyId, ?string $moveTo): void;
}
