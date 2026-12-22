<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

/** Inbox figures and search for dashboards (what the signed-in person can see). */
interface InboxOverview
{
    /**
     * @param  list<string>|null  $companyIds  null = every inbox the person can see
     * @return array{open: int, unassigned: int, mine: int, waiting_over_day: int}
     */
    public function counts(?array $companyIds = null): array;

    /**
     * Conversations whose subject, contact or messages match.
     *
     * @return list<array{id: string, subject: string, contact: string|null, channel: string, status: string, last_message_at: string|null}>
     */
    public function search(string $term, int $limit = 8, ?string $companyId = null): array;
}
