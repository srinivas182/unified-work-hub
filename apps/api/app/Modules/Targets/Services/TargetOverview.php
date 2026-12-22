<?php

declare(strict_types=1);

namespace App\Modules\Targets\Services;

use App\Modules\Targets\Contracts\TimeTargets;
use App\Modules\Targets\Models\Clock;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Late" = a running "finish" clock whose projected due time has passed; "close" = warned but not late yet.
 * Paused clocks are neither.
 */
final readonly class TargetOverview implements TimeTargets
{
    public function overview(array $companyIds, ?array $jobIds = null): array
    {
        $scope = fn (): Builder => Clock::query()->where('kind', 'resolve')->whereIn('company_id', $companyIds)
            ->when($jobIds !== null, fn (Builder $q) => $q->whereIn('job_id', $jobIds ?? []));
        $now = now();
        $since = now()->subDays(30);
        $byCompany = [];
        foreach ($scope()->toBase()->selectRaw(
            'company_id,
             count(*) filter (where stopped_at is null and running_since is not null and due_at < ?) as late,
             count(*) filter (where stopped_at is null and running_since is not null and warned_at is not null and due_at >= ?) as at_risk,
             count(*) filter (where outcome = ? and stopped_at >= ?) as met_30d,
             count(*) filter (where outcome = ? and stopped_at >= ?) as missed_30d',
            [$now, $now, 'met', $since, 'missed', $since],
        )->groupBy('company_id')->get() as $row) {
            $byCompany[(string) $row->company_id] = ['late' => (int) $row->late, 'at_risk' => (int) $row->at_risk, 'met_30d' => (int) $row->met_30d, 'missed_30d' => (int) $row->missed_30d];
        }
        $sum = fn (string $k): int => array_sum(array_column($byCompany, $k));
        $late = array_values(array_map(strval(...), $scope()->whereNull('stopped_at')->whereNotNull('running_since')->where('due_at', '<', $now)
            ->orderBy('due_at')->limit(20)->pluck('job_id')->all()));

        return ['late' => $sum('late'), 'at_risk' => $sum('at_risk'), 'met_30d' => $sum('met_30d'), 'missed_30d' => $sum('missed_30d'), 'late_job_ids' => $late, 'by_company' => $byCompany];
    }
}
