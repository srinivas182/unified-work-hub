<?php

declare(strict_types=1);

namespace App\Support\Setup;

/**
 * One part of a workspace's set-up that can be copied to another workspace
 * (Sprint 48A, ADR-0139): how the work is set up, never who or what it is about.
 * Modules tag their section with "setup.sections" in their service provider.
 */
interface SetupSection
{
    public const TAG = 'setup.sections';

    /** A short stable key, e.g. "workflows". */
    public function key(): string;

    /** Plain words for the preview, e.g. "Workflows". */
    public function label(): string;

    /**
     * The section's items for the companies given. Company ids are replaced with
     * their reference ("@company:c1"), and named people are never included.
     *
     * @param  array<string, string>  $refs  company id => reference
     * @return list<array<string, mixed>>
     */
    public function export(array $refs): array;

    /**
     * One line per item for the owner to check before anything changes.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<string>
     */
    public function describe(array $items): array;

    /**
     * Adds the items to the current workspace. Items for companies that weren't
     * matched are skipped; what already exists by name is left as it is.
     *
     * @param  list<array<string, mixed>>  $items  with company references already turned back into ids
     * @return array{added: int, skipped: int, notes: list<string>}
     */
    public function import(array $items): array;
}
