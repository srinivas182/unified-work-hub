<?php

declare(strict_types=1);

namespace App\Modules\Staff\Contracts;

/**
 * Staff records for other modules (Sprint 26A: leave). No permission checks:
 * callers decide who may see what. Inside the current workspace only.
 */
interface StaffDirectory
{
    public function find(string $recordId): ?StaffRef;

    /** The signed-in person's (or a user's) current record in a company, if any. */
    public function forUser(string $userId, ?string $companyId = null): ?StaffRef;

    /**
     * Current staff (not yet left) in a company, by name.
     *
     * @return list<StaffRef>
     */
    public function current(string $companyId): array;

    /** The current staff record whose work cell number is this one (Sprint 26B: "leave" on WhatsApp). */
    public function forPhone(string $phone, ?string $companyId = null): ?StaffRef;

    /**
     * The departments a person leads: those of the people whose manager they are (R2: AI credit use by department).
     *
     * @return list<array{company_id: string, department: string}>
     */
    public function departmentsLedBy(string $userId): array;
}
