<?php

declare(strict_types=1);

namespace App\Modules\Targets\Contracts;

/** Time target figures for dashboards. */
interface TimeTargets
{
    /**
     * Over companies (or these jobs only): jobs over their time target now, close to it,
     * and how many finished on time in the last 30 days.
     *
     * @param  list<string>  $companyIds
     * @param  list<string>|null  $jobIds  limit to these jobs (e.g. a person's own)
     * @return array{late: int, at_risk: int, met_30d: int, missed_30d: int, late_job_ids: list<string>, by_company: array<string, array{late: int, at_risk: int, met_30d: int, missed_30d: int}>}
     */
    public function overview(array $companyIds, ?array $jobIds = null): array;
}
