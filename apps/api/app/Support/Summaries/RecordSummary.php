<?php

declare(strict_types=1);

namespace App\Support\Summaries;

/**
 * A few numbers at the top of a record's page, such as a client's total owed or a job's
 * checklist progress (Sprint 53E, ADR-0146). The module that owns the record answers
 * first and decides whether the person may see it; other modules add their own figures
 * under their own permissions. Modules tag their summaries with "uwh.summaries".
 *
 * @phpstan-import-type Kpi from \App\Support\Insights\ModuleInsight
 */
interface RecordSummary
{
    public const TAG = 'uwh.summaries';

    /** The kind of record: job, client, supplier, unit, asset, contract, staff, quote or invoice. */
    public function subject(): string;

    /** True for the module that owns the record; it alone decides whether the record can be seen. */
    public function owns(): bool;

    /**
     * The figures, or null when the person can't see the record (from the owner) or
     * can't see this module's figures for it (from anyone else).
     *
     * @return list<Kpi>|null
     */
    public function figures(string $id): ?array;
}
