<?php

declare(strict_types=1);

namespace App\Modules\Time\Summaries;

use App\Modules\Time\Models\TimeEntry;
use App\Modules\Time\Permissions;
use App\Modules\Time\Services\TimeAccess;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;

/** Hours on a job, for people who can see the team’s time (Sprint 53E, ADR-0146). */
final readonly class JobTimeSummary implements RecordSummary
{
    public function __construct(private TimeAccess $access) {}

    public function subject(): string
    {
        return 'job';
    }

    public function owns(): bool
    {
        return false;
    }

    public function figures(string $id): ?array
    {
        $entries = TimeEntry::query()->where('job_id', $id)->get(['company_id', 'minutes', 'billable']);
        $company = $entries->first()?->company_id;
        if ($company === null || ! $this->access->can(Permissions::TEAM, $company)) {
            return null;
        }
        $minutes = (int) $entries->sum('minutes');
        $billable = (int) $entries->where('billable', true)->sum('minutes');

        return [
            Insight::kpi('hours', 'Hours logged', round($minutes / 60, 1), 'hours'),
            Insight::kpi('billable', 'Billable', $minutes > 0 ? (int) round($billable / $minutes * 100) : null, 'percent'),
        ];
    }
}
