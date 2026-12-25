<?php

declare(strict_types=1);

namespace App\Modules\Stock\Contracts;

/** Parts used on jobs, for job costing (published interface, Sprint 40C, ADR-0114). Amounts are at cost, excluding VAT. */
interface JobMaterials
{
    /**
     * Per job: the cost of parts used, less parts given back.
     *
     * @param  list<string>  $jobIds
     * @return array<string, int> job id => cost in cents
     */
    public function forJobs(array $jobIds): array;
}
