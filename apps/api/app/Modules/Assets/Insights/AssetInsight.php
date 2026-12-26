<?php

declare(strict_types=1);

namespace App\Modules\Assets\Insights;

use App\Modules\Assets\Models\Asset;
use App\Modules\Assets\Models\Event;
use App\Modules\Assets\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Assets: in use, in for repair, warranties ending, value at cost, by kind (Sprint 53C, ADR-0146). */
final readonly class AssetInsight implements ModuleInsight
{
    public function __construct(private Access $access) {}

    public function module(): string
    {
        return 'assets';
    }

    public function switchKey(): string
    {
        return 'assets';
    }

    public function insights(?string $companyId): array
    {
        $companies = Insight::companies($this->allowed([Permissions::VIEW, Permissions::MANAGE, Permissions::MAINTAIN]), $companyId, 'You can’t see assets here.');
        $live = fn (): Builder => Asset::query()->whereIn('company_id', $companies)->where('status', '!=', 'retired');
        $warranty = $live()->whereBetween('warranty_until', [now(Insight::TZ)->toDateString(), now(Insight::TZ)->addDays(60)->toDateString()])->count();

        return [
            'kpis' => [
                Insight::kpi('total', 'Assets', $live()->count(), link: '/assets'),
                Insight::kpi('repair', 'In for repair', $live()->where('status', 'in_repair')->count(), tone: 'warn'),
                Insight::kpi('warranty', 'Warranties ending in 60 days', $warranty, tone: $warranty > 0 ? 'warn' : 'neutral'),
                Insight::kpi('value', 'Value at cost', (int) $live()->sum('cost_minor'), 'rands'),
            ],
            'series' => ['title' => 'Faults and services logged each week', 'unit' => 'events', 'points' => Insight::weekly(Event::query()->whereIn('company_id', $companies), 'created_at')],
            'breakdown' => ['title' => 'Assets by kind', 'items' => Insight::byStatus($live(), ['equipment' => 'Equipment', 'vehicle' => 'Vehicles', 'it' => 'IT', 'tool' => 'Tools'], 'kind')],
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
