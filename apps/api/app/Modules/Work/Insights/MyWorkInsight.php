<?php

declare(strict_types=1);

namespace App\Modules\Work\Insights;

use App\Modules\Work\Models\JobTask;
use App\Modules\Work\Services\JobAccess;
use App\Modules\Work\Services\JobQuery;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** My work: my open jobs, late, due today, my checklist items, finished this week (Sprint 53D, ADR-0146). */
final readonly class MyWorkInsight implements ModuleInsight
{
    public function __construct(private JobQuery $jobs, private JobAccess $access) {}

    public function module(): string
    {
        return 'my-work';
    }

    public function switchKey(): string
    {
        return 'work';
    }

    public function insights(?string $companyId): array
    {
        $mine = fn (): Builder => $this->jobs->build(['company_id' => $companyId, 'owner' => 'me']);
        $open = fn (): Builder => $mine()->whereIn('status_category', ['open', 'active']);
        $late = $open()->where('due_at', '<', now())->count();
        $todayEnd = Carbon::now(Insight::TZ)->endOfDay()->utc();
        $tasks = JobTask::query()->where('owner_id', $this->access->userId())->whereNull('done_at')
            ->whereIn('job_id', $this->jobs->build(['company_id' => $companyId])->select('work_jobs.id'))->count();
        $words = ['urgent' => 'Urgent', 'high' => 'High', 'normal' => 'Normal', 'low' => 'Low'];
        $by = $open()->toBase()->selectRaw('priority, count(*) as n')->groupBy('priority')->pluck('n', 'priority');

        return [
            'kpis' => [
                Insight::kpi('open', 'My open jobs', $open()->count(), link: '/my-work'),
                Insight::kpi('late', 'Late', $late, tone: Insight::zeroIsGood($late)),
                Insight::kpi('today', 'Due today', $open()->whereBetween('due_at', [now(), $todayEnd])->count(), tone: 'warn'),
                Insight::kpi('tasks', 'Checklist items for me', $tasks),
                Insight::kpi('done_week', 'I finished this week', $mine()->where('status_category', 'done')->where('closed_at', '>=', Insight::startOfWeek())->count(), tone: 'good'),
            ],
            'series' => ['kpi' => 'done_week', 'title' => 'Jobs I finished each week', 'unit' => 'jobs', 'points' => Insight::weekly($mine()->where('status_category', 'done'), 'closed_at')],
            'breakdown' => ['title' => 'My open jobs by priority', 'kind' => 'segments',  'items' => array_values(array_filter(array_map(fn (string $k): array => ['label' => $words[$k], 'value' => (int) ($by[$k] ?? 0)], array_keys($words)), fn (array $i): bool => $i['value'] > 0))],
        ];
    }
}
