<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Insights;

use App\Modules\Workflows\Models\Run;
use App\Modules\Workflows\Models\Workflow;
use App\Modules\Workflows\Services\WorkflowAccess;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/** Workflows: switched on, runs this week, waiting now, stopped with a problem, by workflow (Sprint 53D, ADR-0146). */
final readonly class WorkflowInsight implements ModuleInsight
{
    public function __construct(private WorkflowAccess $access) {}

    public function module(): string
    {
        return 'workflows';
    }

    public function switchKey(): string
    {
        return 'workflows';
    }

    public function insights(?string $companyId): array
    {
        $flows = $this->access->visible(Workflow::query())->when($companyId !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('company_id', $companyId)->orWhereNull('company_id')))->get(['id', 'name', 'status']);
        if ($flows->isEmpty() && ! $this->access->can('workflows.workflow.view', $companyId)) {
            throw new AuthorizationException('You can’t see workflows here.');
        }
        $runs = fn (): Builder => Run::query()->whereIn('workflow_id', $flows->modelKeys())->when($companyId !== null, fn (Builder $q) => $q->where('company_id', $companyId));
        $failed = $runs()->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count();
        $names = $flows->pluck('name', 'id');
        $by = $runs()->where('created_at', '>=', Insight::startOfMonth())->toBase()->selectRaw('workflow_id, count(*) as n')->groupBy('workflow_id')->orderByDesc('n')->limit(6)->pluck('n', 'workflow_id');

        return [
            'kpis' => [
                Insight::kpi('on', 'Switched on', $flows->where('status', 'on')->count(), hint: $flows->count().' in all', link: '/workflows'),
                Insight::kpi('week', 'Runs this week', $runs()->where('created_at', '>=', Insight::startOfWeek())->count()),
                Insight::kpi('waiting', 'Waiting on someone now', $runs()->where('status', 'running')->whereNotNull('waiting_kind')->count()),
                Insight::kpi('failed', 'Stopped with a problem (7 days)', $failed, tone: Insight::zeroIsGood($failed)),
            ],
            'series' => ['kpi' => 'week', 'title' => 'Runs each week', 'unit' => 'runs', 'points' => Insight::weekly($runs(), 'created_at')],
            'breakdown' => count($by) > 0 ? ['title' => 'This month, by workflow', 'items' => array_values(array_map(fn (string $k, mixed $n): array => ['label' => (string) ($names[$k] ?? 'Workflow'), 'value' => (int) $n], array_keys($by->all()), $by->all()))] : null,
        ];
    }
}
