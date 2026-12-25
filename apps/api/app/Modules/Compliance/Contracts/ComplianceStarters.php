<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Contracts;

/**
 * Lets setup add an industry's ready-made checks (Sprint 44C, ADR-0126):
 * a restaurant starts with fridge temperatures, a factory with machine guards.
 */
interface ComplianceStarters
{
    /**
     * Adds the named ready-made checks the company doesn't have yet.
     *
     * @param  list<string>  $keys  keys from the Compliance library
     * @return list<string> the names of the checks added
     */
    public function addStarters(string $companyId, array $keys): array;

    /**
     * The names of ready-made checks, to show before setup adds them.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function starterNames(array $keys): array;
}
