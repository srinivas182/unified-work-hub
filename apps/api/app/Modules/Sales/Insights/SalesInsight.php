<?php

declare(strict_types=1);

namespace App\Modules\Sales\Insights;

use App\Modules\Sales\Models\Deal;
use App\Modules\Sales\Models\Stage;
use App\Modules\Sales\Permissions;
use App\Modules\Sales\Services\SalesAccess;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Sales: open pipeline and its likely value, won this month, win rate, by stage (Sprint 53D, ADR-0146). */
final readonly class SalesInsight implements ModuleInsight
{
    public function __construct(private SalesAccess $access) {}

    public function module(): string
    {
        return 'sales';
    }

    public function switchKey(): string
    {
        return 'sales';
    }

    public function insights(?string $companyId): array
    {
        $companies = Insight::companies($this->access->companies(Permissions::VIEW), $companyId, 'You can’t see deals here.');
        $deals = fn (): Builder => Deal::query()->whereIn('company_id', $companies);
        $stages = Stage::query()->whereIn('company_id', $companies)->get(['id', 'name', 'probability'])->keyBy('id');
        $open = $deals()->where('status', 'open')->get(['stage_id', 'value_minor']);
        $weighted = (int) $open->sum(fn (Deal $d): int => intdiv($d->value_minor * (int) ($stages->get($d->stage_id)->probability ?? 0), 100));
        $closed = $deals()->whereIn('status', ['won', 'lost'])->where('closed_at', '>=', now()->subDays(90));
        $won = (clone $closed)->where('status', 'won')->count();
        $all = (clone $closed)->count();
        $byStage = [];
        foreach ($open->groupBy('stage_id') as $stageId => $group) {
            $name = (string) ($stages->get($stageId)->name ?? 'Other');
            $byStage[$name] = ($byStage[$name] ?? 0) + (int) $group->sum('value_minor');
        }

        return [
            'kpis' => [
                Insight::kpi('pipeline', 'Open deals', (int) $open->sum('value_minor'), 'rands', hint: $open->count().' deals', link: '/sales'),
                Insight::kpi('weighted', 'Likely to close', $weighted, 'rands', hint: 'Each deal times its stage’s chance'),
                Insight::kpi('won_month', 'Won this month', (int) $deals()->where('status', 'won')->where('closed_at', '>=', Insight::startOfMonth())->sum('value_minor'), 'rands', 'good'),
                Insight::target(Insight::kpi('win_rate', 'Win rate (90 days)', $all > 0 ? (int) round($won / $all * 100) : null, 'percent', $all > 0 && $won / $all < 0.35 ? 'warn' : 'good', hint: "{$won} of {$all} closed"), 35),
            ],
            'series' => ['title' => 'Won each week', 'unit' => 'rands', 'points' => Insight::weeklyRands($deals()->where('status', 'won'), 'closed_at', 'value_minor')],
            'breakdown' => $byStage !== [] ? ['title' => 'Open deals by stage', 'kind' => 'segments',  'format' => 'rands', 'items' => array_map(fn (string $k, int $v): array => ['label' => $k, 'value' => (int) round($v / 100)], array_keys($byStage), array_values($byStage))] : null,
        ];
    }
}
