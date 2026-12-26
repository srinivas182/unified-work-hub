<?php

declare(strict_types=1);

namespace App\Modules\Time\Insights;

use App\Modules\Identity\Contracts\People;
use App\Modules\Time\Models\TimeEntry;
use App\Modules\Time\Permissions;
use App\Modules\Time\Services\TimeAccess;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/**
 * Time: hours this week and month, the billable share, and a clock still running.
 * People who can see the team get the team's hours; everyone else sees only their own (Sprint 53A, ADR-0146).
 */
final readonly class TimeInsight implements ModuleInsight
{
    public function __construct(private TimeAccess $access, private People $people) {}

    public function module(): string
    {
        return 'time';
    }

    public function switchKey(): string
    {
        return 'time';
    }

    public function insights(?string $companyId): array
    {
        $me = $this->access->userId();
        $base = function () use ($companyId, $me): Builder {
            $q = TimeEntry::query();
            $q->where(function (Builder $w) use ($companyId, $me): void {
                $w->whereRaw('false');
                foreach ($this->companies($companyId) as $c) {
                    $this->access->can(Permissions::TEAM, $c)
                        ? $w->orWhere('company_id', $c)
                        : $w->orWhere(fn (Builder $o) => $o->where('company_id', $c)->where('user_id', $me));
                }
            });

            return $q;
        };
        $hours = fn (Builder $q): float => round(((int) $q->sum('minutes')) / 60, 1);
        $month = $base()->where('worked_on', '>=', Insight::startOfMonth()->setTimezone(Insight::TZ)->toDateString());
        $monthMinutes = (int) (clone $month)->sum('minutes');
        $billable = (int) (clone $month)->where('billable', true)->sum('minutes');
        $team = $base()->where('worked_on', '>=', Insight::startOfWeek()->setTimezone(Insight::TZ)->toDateString())->toBase()->selectRaw('user_id, sum(minutes) as m')->groupBy('user_id')->orderByDesc('m')->limit(8)->pluck('m', 'user_id');
        $names = $this->people->names(array_map('strval', array_keys($team->all())));
        $running = $base()->whereNotNull('started_at')->whereNull('ended_at')->count();

        return [
            'kpis' => [
                Insight::kpi('week', 'Hours this week', $hours($base()->where('worked_on', '>=', Insight::startOfWeek()->setTimezone(Insight::TZ)->toDateString())), 'hours', link: '/time'),
                Insight::kpi('month', 'Hours this month', round($monthMinutes / 60, 1), 'hours'),
                Insight::target(Insight::kpi('billable', 'Billable this month', $monthMinutes > 0 ? (int) round($billable / $monthMinutes * 100) : null, 'percent', $monthMinutes > 0 && $billable / $monthMinutes < 0.75 ? 'warn' : 'good'), 75),
                Insight::kpi('running', 'Clocks running now', $running),
            ],
            'series' => ['kpi' => 'week', 'title' => 'Hours each week', 'unit' => 'hours', 'points' => array_map(fn (array $p): array => ['key' => $p['key'], 'value' => round($p['value'] / 60, 1)], Insight::weekly($base(), 'worked_on', sum: 'minutes', dateOnly: true))],
            'breakdown' => count($team) > 1 ? ['title' => 'This week, by person (hours)', 'kind' => 'ranked', 'people' => true,  'items' => array_values(array_map(fn (string $u, mixed $m): array => ['label' => $names[$u] ?? 'Someone', 'value' => round((int) $m / 60, 1)], array_keys($team->all()), $team->all()))] : null,
        ];
    }

    /** @return list<string> */
    private function companies(?string $companyId): array
    {
        $mine = array_values(array_filter(array_unique([...$this->access->companiesIn(Permissions::LOG), ...$this->access->companiesIn(Permissions::TEAM)]), fn (string $c): bool => $this->access->can(Permissions::LOG, $c) || $this->access->can(Permissions::TEAM, $c)));
        $out = $companyId !== null ? array_values(array_intersect($mine, [$companyId])) : $mine;

        return $out === [] ? throw new AuthorizationException('You can’t see time here.') : $out;
    }
}
