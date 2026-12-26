<?php

declare(strict_types=1);

namespace App\Modules\Work\Insights;

use App\Modules\Work\Services\JobQuery;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Support\Carbon;

/** Jobs: open, overdue, due today and finished this week (Sprint 53A, ADR-0146). */
final readonly class JobInsight implements ModuleInsight
{
    public function __construct(private JobQuery $query) {}

    public function module(): string
    {
        return 'work';
    }

    public function switchKey(): string
    {
        return 'work';
    }

    public function insights(?string $companyId): array
    {
        $base = fn () => $this->query->build(['company_id' => $companyId]);
        $todayEnd = Carbon::now(Insight::TZ)->endOfDay()->utc();
        $row = $base()->toBase()->selectRaw(
            "count(*) filter (where status_category in ('open','active')) as open,
             count(*) filter (where status_category in ('open','active') and due_at < ?) as overdue,
             count(*) filter (where status_category in ('open','active') and due_at between ? and ?) as today,
             count(*) filter (where status_category in ('open','active') and owner_id is null) as unassigned,
             count(*) filter (where status_category = 'done' and closed_at >= ?) as done_week",
            [now(), now(), $todayEnd, Insight::startOfWeek()],
        )->first();
        $byPriority = $base()->whereIn('status_category', ['open', 'active'])->toBase()->selectRaw('priority, count(*) as n')->groupBy('priority')->pluck('n', 'priority');
        $words = ['urgent' => 'Urgent', 'high' => 'High', 'normal' => 'Normal', 'low' => 'Low'];

        return [
            'kpis' => [
                Insight::kpi('open', 'Open jobs', (int) ($row->open ?? 0), link: '/jobs'),
                Insight::kpi('overdue', 'Overdue', (int) ($row->overdue ?? 0), tone: Insight::zeroIsGood((int) ($row->overdue ?? 0)), link: '/jobs?due=overdue'),
                Insight::kpi('today', 'Due today', (int) ($row->today ?? 0), tone: 'warn', link: '/jobs?due=today'),
                Insight::kpi('unassigned', 'Nobody on it', (int) ($row->unassigned ?? 0), tone: Insight::zeroIsGood((int) ($row->unassigned ?? 0)), link: '/jobs?owner=none'),
                Insight::kpi('done_week', 'Finished this week', (int) ($row->done_week ?? 0), tone: 'good'),
            ],
            'series' => ['kpi' => 'done_week', 'title' => 'Jobs finished each week', 'unit' => 'jobs', 'points' => Insight::weekly($base()->where('status_category', 'done'), 'closed_at')],
            'breakdown' => ['title' => 'Open jobs by priority', 'kind' => 'segments',  'items' => array_values(array_filter(array_map(fn (string $k): array => ['label' => $words[$k], 'value' => (int) ($byPriority[$k] ?? 0)], array_keys($words)), fn (array $i): bool => $i['value'] > 0))],
        ];
    }
}
