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

    /**
     * The clocks of these jobs for boards (Sprint 25A): reply and fix, with how much is used and where they stand.
     *
     * @param  list<string>  $jobIds
     * @return array<string, list<array{kind: string, target_minutes: int, used_minutes: int, due_at: string|null, paused: bool, stage: string, stopped_at: string|null}>>
     */
    public function clocksFor(array $jobIds): array;

    /**
     * Makes time targets for a job type in a company if it has none yet (Sprint 25A: the service desk's defaults).
     *
     * @param  list<array{priority: string|null, respond_minutes: int|null, resolve_minutes: int, name: string}>  $rules
     * @param  list<string>  $pauseStatuses
     */
    public function ensureRules(string $companyId, string $jobTypeKey, array $rules, array $pauseStatuses): void;
}
