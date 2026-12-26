<?php

declare(strict_types=1);

namespace App\Modules\Property\Insights;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Property\Models\Lease;
use App\Modules\Property\Models\Repair;
use App\Modules\Property\Models\Unit;
use App\Modules\Property\Permissions;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Property: units, let, leases ending, repairs waiting, rent roll (Sprint 53C, ADR-0146). */
final readonly class PropertyInsight implements ModuleInsight
{
    public function __construct(private Access $access) {}

    public function module(): string
    {
        return 'property';
    }

    public function switchKey(): string
    {
        return 'property';
    }

    public function insights(?string $companyId): array
    {
        $companies = Insight::companies($this->allowed([Permissions::MANAGE, Permissions::INSPECT]), $companyId, 'You can’t see properties here.');
        $units = Unit::query()->whereIn('company_id', $companies)->whereNull('archived_at')->count();
        $active = fn (): Builder => Lease::query()->whereIn('company_id', $companies)->where('status', 'active');
        $let = $active()->distinct()->count('unit_id');
        $today = now(Insight::TZ)->toDateString();
        $ending = $active()->whereBetween('ends_on', [$today, now(Insight::TZ)->addDays(60)->toDateString()])->count();
        $repairs = fn (): Builder => Repair::query()->whereIn('company_id', $companies);
        $open = $repairs()->whereNotIn('status', ['fixed', 'declined', 'cancelled']);

        $soonLeases = $active()->whereBetween('ends_on', [$today, now(Insight::TZ)->addDays(120)->toDateString()])->get(['unit_id', 'ends_on']);
        $unitNames = Unit::query()->whereIn('id', $soonLeases->pluck('unit_id'))->get(['id', 'label', 'building'])->mapWithKeys(fn (Unit $u): array => [$u->id => trim(($u->building ?? '').' '.$u->label)]);
        $timeline = Insight::timeline('Leases ending', $soonLeases->map(fn (Lease $l): array => [$l->ends_on, (string) ($unitNames[$l->unit_id] ?? 'Unit')]));

        return [
            'kpis' => [
                Insight::target(Insight::kpi('occupancy', 'Units let', $units > 0 ? (int) round($let / $units * 100) : null, 'percent', $units > 0 && $let / $units < 0.95 ? 'warn' : 'good', hint: "{$let} of {$units} units", link: '/property'), 95),
                Insight::kpi('rent', 'Rent per month', (int) $active()->sum('rent_minor'), 'rands'),
                Insight::kpi('ending', 'Leases ending in 60 days', $ending, tone: $ending > 0 ? 'warn' : 'neutral'),
                Insight::kpi('repairs', 'Repairs open', (clone $open)->count(), tone: (clone $open)->count() > 0 ? 'warn' : 'good'),
            ],
            'series' => ['title' => 'Repairs reported each week', 'unit' => 'repairs', 'points' => Insight::weekly($repairs(), 'created_at')],
            'breakdown' => ['title' => 'Open repairs, by where they stand', 'kind' => 'segments',  'items' => Insight::byStatus(clone $open, ['asked' => 'Waiting for a quote', 'quoted' => 'Quote to approve', 'approved' => 'Approved, being fixed'])],
            'timeline' => $timeline,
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
