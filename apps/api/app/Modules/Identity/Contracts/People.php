<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Illuminate\Notifications\Notification;

/**
 * Published facts about people in the current group, for modules that show
 * or notify people (jobs, inbox). No contact details leave Identity: other
 * modules get names, and Identity delivers notifications itself.
 */
interface People
{
    /**
     * Names for these people, keyed by user id. Unknown ids are left out.
     *
     * @param  list<string>  $userIds
     * @return array<string, string>
     */
    public function names(array $userIds): array;

    /**
     * Active people with a paid (non-guest) role in a company, or group-wide.
     *
     * @return list<array{id: string, name: string}>
     */
    public function assignable(string $companyId): array;

    public function isAssignable(string $userId, string $companyId): bool;

    /**
     * Active people with a paid (non-guest) role anywhere in the group:
     * the people someone can chat with.
     *
     * @return list<array{id: string, name: string}>
     */
    public function colleagues(): array;

    public function isColleague(string $userId): bool;

    /**
     * Active members holding a system role: in one company, or group-wide
     * (company null) for group roles such as group_owner.
     *
     * @return list<string> user ids
     */
    public function withRole(string $role, ?string $companyId): array;

    /**
     * Verified cell numbers (E.164) of these members, for WhatsApp messages.
     *
     * @param  list<string>  $userIds
     * @return array<string, string> user id => number
     */
    public function verifiedPhones(array $userIds): array;

    /** Is this person an active guest in this company? */
    public function isGuest(string $userId, string $companyId): bool;

    /**
     * Sends a notification to these people (queued). Unknown ids are skipped.
     *
     * @param  list<string>  $userIds
     */
    public function notify(array $userIds, Notification $notification): void;
}
