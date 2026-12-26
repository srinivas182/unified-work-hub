<?php

declare(strict_types=1);

namespace App\Modules\Work\Insights;

use App\Modules\Work\Models\KeyDate;
use App\Modules\Work\Services\JobQuery;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Key dates on jobs: overdue, due in 7 and 30 days, done this month, by kind (Sprint 53C, ADR-0146). */
final readonly class KeyDateInsight implements ModuleInsight
{
    public function __construct(private JobQuery $jobs) {}

    public function module(): string
    {
        return 'keydates';
    }

    public function switchKey(): string
    {
        return 'work';
    }

    public function insights(?string $companyId): array
    {
        $visible = $this->jobs->build(['company_id' => $companyId])->select('work_jobs.id');
        $base = fn (): Builder => KeyDate::query()->whereIn('job_id', clone $visible);
        $open = fn (): Builder => $base()->whereNull('done_at');
        $today = now(Insight::TZ)->toDateString();
        $overdue = $open()->where('due_on', '<', $today)->count();

        return [
            'kpis' => [
                Insight::kpi('overdue', 'Overdue', $overdue, tone: Insight::zeroIsGood($overdue), link: '/key-dates'),
                Insight::kpi('week', 'Due in 7 days', $open()->whereBetween('due_on', [$today, now(Insight::TZ)->addDays(7)->toDateString()])->count(), tone: 'warn'),
                Insight::kpi('month', 'Due in 30 days', $open()->whereBetween('due_on', [$today, now(Insight::TZ)->addDays(30)->toDateString()])->count()),
                Insight::kpi('done_month', 'Done this month', $base()->where('done_at', '>=', Insight::startOfMonth())->count(), tone: 'good'),
            ],
            'series' => ['kpi' => 'done_month', 'title' => 'Key dates done each week', 'unit' => 'dates', 'points' => Insight::weekly($base()->whereNotNull('done_at'), 'done_at')],
            'breakdown' => null,
        ];
    }
}
