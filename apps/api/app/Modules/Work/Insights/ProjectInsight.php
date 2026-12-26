<?php

declare(strict_types=1);

namespace App\Modules\Work\Insights;

use App\Modules\Work\Models\Job;
use App\Modules\Work\Services\JobQuery;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Projects: running, late, finishing in 30 days, and each project's progress (Sprint 53D, ADR-0146). */
final readonly class ProjectInsight implements ModuleInsight
{
    public function __construct(private JobQuery $jobs) {}

    public function module(): string
    {
        return 'projects';
    }

    public function switchKey(): string
    {
        return 'work';
    }

    public function insights(?string $companyId): array
    {
        $visible = fn (): Builder => $this->jobs->build(['company_id' => $companyId]);
        $projects = $visible()->whereIn('work_jobs.id', Job::query()->select('parent_id')->whereNotNull('parent_id'))->get(['work_jobs.id', 'work_jobs.title', 'work_jobs.status_category']);
        $kids = Job::query()->whereIn('parent_id', $projects->modelKeys())->whereNull('archived_at')->get(['parent_id', 'status_category', 'due_at', 'closed_at'])->groupBy('parent_id');
        $now = now();
        $running = 0;
        $late = 0;
        $soon = 0;
        $progress = [];
        foreach ($projects as $p) {
            $list = $kids->get($p->id) ?? collect();
            $total = $list->count();
            $done = $list->whereIn('status_category', ['done', 'cancelled'])->count();
            $isOpen = in_array($p->status_category, ['open', 'active'], true) && ($total === 0 || $done < $total);
            if (! $isOpen) {
                continue;
            }
            $running++;
            if ($list->contains(fn (Job $j): bool => in_array($j->status_category, ['open', 'active'], true) && $j->due_at !== null && $j->due_at->lt($now))) {
                $late++;
            }
            $end = $list->pluck('due_at')->filter()->max();
            if ($end !== null && $end->between($now, $now->copy()->addDays(30))) {
                $soon++;
            }
            $progress[] = ['label' => $p->title, 'value' => $total > 0 ? (int) round($done / $total * 100) : 0];
        }
        usort($progress, fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        return [
            'kpis' => [
                Insight::kpi('running', 'Projects running', $running, link: '/projects'),
                Insight::kpi('late', 'With late jobs', $late, tone: Insight::zeroIsGood($late)),
                Insight::kpi('soon', 'Finishing in 30 days', $soon),
                Insight::kpi('done_week', 'Project jobs finished this week', Job::query()->whereIn('parent_id', $projects->modelKeys())->where('status_category', 'done')->where('closed_at', '>=', Insight::startOfWeek())->count(), tone: 'good'),
            ],
            'series' => ['kpi' => 'done_week', 'title' => 'Project jobs finished each week', 'unit' => 'jobs', 'points' => Insight::weekly(Job::query()->whereIn('parent_id', $projects->modelKeys())->where('status_category', 'done'), 'closed_at')],
            'breakdown' => $progress !== [] ? ['title' => 'How far each project is (% of jobs done)', 'kind' => 'meters',  'items' => array_slice($progress, 0, 6)] : null,
        ];
    }
}
