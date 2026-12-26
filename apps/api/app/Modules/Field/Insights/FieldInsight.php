<?php

declare(strict_types=1);

namespace App\Modules\Field\Insights;

use App\Modules\Field\Models\Visit;
use App\Modules\Field\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;

/** Field visits: today, this week, finished, by area. Technicians see their own visits (Sprint 53C, ADR-0146). */
final readonly class FieldInsight implements ModuleInsight
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function module(): string
    {
        return 'field';
    }

    public function switchKey(): string
    {
        return 'field';
    }

    public function insights(?string $companyId): array
    {
        $dispatch = $this->allowed([Permissions::DISPATCH]);
        $companies = Insight::companies([...$dispatch, ...$this->allowed([Permissions::WORK])], $companyId, 'You can’t see visits here.');
        $me = (string) $this->auth->guard()->id();
        $base = function () use ($companies, $dispatch, $me): Builder {
            return Visit::query()->where(function (Builder $w) use ($companies, $dispatch, $me): void {
                $w->whereRaw('false');
                foreach ($companies as $c) {
                    in_array($c, $dispatch, true) ? $w->orWhere('company_id', $c) : $w->orWhere(fn (Builder $o) => $o->where('company_id', $c)->where('technician_id', $me));
                }
            });
        };
        $dayStart = Insight::startOfToday();
        $dayEnd = $dayStart->copy()->addDay();
        $unassigned = $base()->where('status', 'planned')->whereNull('technician_id')->count();
        $areas = $base()->where('starts_at', '>=', Insight::startOfWeek())->where('starts_at', '<', Insight::startOfWeek()->addWeek())->whereNotNull('area')
            ->toBase()->selectRaw('area, count(*) as n')->groupBy('area')->orderByDesc('n')->limit(6)->pluck('n', 'area');

        $heatmap = Insight::weekHours($base()->whereNotNull('starts_at'), 'starts_at', 'When visits happen (last 8 weeks)');

        return [
            'kpis' => [
                Insight::kpi('today', 'Visits today', $base()->whereBetween('starts_at', [$dayStart, $dayEnd])->count(), link: '/field'),
                Insight::kpi('week', 'Visits this week', $base()->where('starts_at', '>=', Insight::startOfWeek())->where('starts_at', '<', Insight::startOfWeek()->addWeek())->count()),
                Insight::kpi('unassigned', 'Nobody sent yet', $unassigned, tone: Insight::zeroIsGood($unassigned)),
                Insight::kpi('done_week', 'Finished this week', $base()->where('status', 'done')->where('finished_at', '>=', Insight::startOfWeek())->count(), tone: 'good'),
            ],
            'series' => ['kpi' => 'done_week', 'title' => 'Visits finished each week', 'unit' => 'visits', 'points' => Insight::weekly($base()->where('status', 'done'), 'finished_at')],
            'breakdown' => count($areas) > 0 ? ['title' => 'This week, by area', 'items' => array_values(array_map(fn (string $k, mixed $n): array => ['label' => $k, 'value' => (int) $n], array_keys($areas->all()), $areas->all()))] : null,
            'heatmap' => $heatmap,
        ];
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function allowed(array $permissions): array
    {
        $out = [];
        foreach ($permissions as $p) {
            foreach ($this->access->companiesWhere($p) as $c) {
                if (! $this->access->isGuestIn($c)) {
                    $out[] = $c;
                }
            }
        }

        return array_values(array_unique($out));
    }
}
