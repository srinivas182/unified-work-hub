<?php

declare(strict_types=1);

namespace App\Support\Privacy;

/**
 * One module's share of a person's data (Sprint 31D, ADR-0085).
 *
 * Modules register a source with the `uwh.personal-data` container tag. Identity
 * collects them for "download my data" (POPIA s23) and runs them for an approved
 * deletion (s24). Both run inside the group's tenant context, so a source only
 * ever sees this group's rows.
 */
interface PersonalDataSource
{
    /** Short heading for this part of the export, like "Chat messages". */
    public function label(): string;

    /**
     * Everything this module holds about the person, as plain values.
     *
     * @return array<array-key, mixed>
     */
    public function export(string $userId): array;

    /**
     * Delete or anonymise what this module holds about the person.
     *
     * Records the law says we must keep (employment, tax, audit) are left and
     * explained in the returned list, which is shown to the person.
     *
     * @return list<string> What was kept, and why
     */
    public function erase(string $userId): array;
}
