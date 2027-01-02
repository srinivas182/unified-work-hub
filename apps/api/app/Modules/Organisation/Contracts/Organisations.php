<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Contracts;

use App\Modules\Organisation\Data\GroupSummary;
use App\Modules\Organisation\Data\NewGroup;
use App\Support\Mail\MailBrand;

/**
 * Published interface of the Organisation module. Other modules use this,
 * never the module's tables.
 */
interface Organisations
{
    /**
     * Creates a group, its first company and its platform web address. The
     * caller's work in `$within` runs in the new group's tenant context, in the
     * same database transaction, so everything is created together or not at all.
     *
     * @template T
     *
     * @param  callable(GroupSummary): T  $within
     * @return T
     */
    public function createGroup(NewGroup $group, callable $within): mixed;

    /** The current tenant's group, or null without a tenant context. */
    public function currentGroup(): ?GroupSummary;

    /**
     * Every workspace on this server with a working address (for server-wide jobs, 2 Jan 2027).
     *
     * @return list<string>
     */
    public function groupIdsOnThisServer(): array;

    /**
     * Ids of all companies in the current group.
     *
     * @return list<string>
     */
    public function companyIds(): array;

    /**
     * Names of the active companies in the current group.
     *
     * @return array<string, string> company id => name
     */
    public function companyNames(): array;

    /**
     * Name, logo and colour for emails about a company (or, with null, the
     * group). Falls back to the platform's look without a workspace.
     */
    public function mailBrand(?string $companyId = null): MailBrand;

    /** The main active web address of a company in the current group, or null if it has none of its own. */
    public function companyHost(string $companyId): ?string;

    /**
     * A company's own words for things ("matter" instead of "job"), with the defaults for the rest.
     *
     * @return array<string, string> term key => word, e.g. job.singular => matter
     */
    public function wording(?string $companyId): array;
}
