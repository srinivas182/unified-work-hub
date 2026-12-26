<?php

declare(strict_types=1);

namespace App\Modules\Staff\Insights;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Staff\Models\StaffRecord;
use App\Modules\Staff\Permissions;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Staff: people, joined in 90 days, leaving soon, by department (Sprint 53C, ADR-0146). People managers only. */
final readonly class StaffInsight implements ModuleInsight
{
    public function __construct(private Access $access) {}

    public function module(): string
    {
        return 'staff';
    }

    public function switchKey(): string
    {
        return 'staff';
    }

    public function insights(?string $companyId): array
    {
        $companies = Insight::companies($this->allowed([Permissions::MANAGE]), $companyId, 'You can’t see staff records here.');
        $today = now(Insight::TZ)->toDateString();
        $current = fn (): Builder => StaffRecord::query()->whereIn('company_id', $companies)->where('start_date', '<=', $today)->where(fn (Builder $q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today));
        $leaving = StaffRecord::query()->whereIn('company_id', $companies)->whereBetween('end_date', [$today, now(Insight::TZ)->addDays(60)->toDateString()])->count();
        $starting = StaffRecord::query()->whereIn('company_id', $companies)->where('start_date', '>', $today)->count();
        $depts = $current()->toBase()->selectRaw("coalesce(nullif(department, ''), 'No department') as k, count(*) as n")->groupBy('k')->orderByDesc('n')->limit(6)->pluck('n', 'k');

        return [
            'kpis' => [
                Insight::kpi('people', 'People', $current()->count(), link: '/staff'),
                Insight::kpi('joined', 'Joined in the last 90 days', $current()->where('start_date', '>=', now(Insight::TZ)->subDays(90)->toDateString())->count(), tone: 'good'),
                Insight::kpi('starting', 'Starting soon', $starting, hint: 'First-day notes go out automatically'),
                Insight::kpi('leaving', 'Leaving in 60 days', $leaving, tone: $leaving > 0 ? 'warn' : 'neutral'),
            ],
            'series' => ['title' => 'People starting each week', 'unit' => 'people', 'points' => Insight::weekly(StaffRecord::query()->whereIn('company_id', $companies), 'start_date', dateOnly: true)],
            'breakdown' => count($depts) > 0 ? ['title' => 'People by department', 'kind' => 'ranked',  'items' => array_values(array_map(fn (string $k, mixed $n): array => ['label' => $k, 'value' => (int) $n], array_keys($depts->all()), $depts->all()))] : null,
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
