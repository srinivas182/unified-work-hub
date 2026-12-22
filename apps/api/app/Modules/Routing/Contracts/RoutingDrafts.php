<?php

declare(strict_types=1);

namespace App\Modules\Routing\Contracts;

/** Proposed routing rules from other modules (published interface). */
interface RoutingDrafts
{
    /**
     * Proposes a rule sending requests with these words to a company. It stays
     * off until a group admin approves it. Returns the rule id, or null when
     * there is nothing to propose.
     *
     * @param  list<string>  $words
     */
    public function propose(string $companyId, string $name, array $words): ?string;
}
