<?php

declare(strict_types=1);

namespace App\Modules\Devices\Insights;

use App\Modules\Devices\Models\Contract;
use App\Modules\Devices\Models\Device;
use App\Modules\Devices\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Client devices: devices looked after, contracts, monthly fees, warranties ending, visits due (Sprint 53C, ADR-0146). */
final readonly class DeviceInsight implements ModuleInsight
{
    public function __construct(private Access $access) {}

    public function module(): string
    {
        return 'devices';
    }

    public function switchKey(): string
    {
        return 'devices';
    }

    public function insights(?string $companyId): array
    {
        $companies = Insight::companies($this->allowed([Permissions::DEVICES, Permissions::CONTRACTS]), $companyId, 'You can’t see client devices here.');
        $devices = fn (): Builder => Device::query()->whereIn('company_id', $companies)->whereNull('archived_at');
        $today = now(Insight::TZ)->toDateString();
        $contracts = fn (): Builder => Contract::query()->whereIn('company_id', $companies)->where('starts_on', '<=', $today)->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
        $warranty = $devices()->whereBetween('warranty_ends_on', [$today, now(Insight::TZ)->addDays(60)->toDateString()])->count();
        $visits = $contracts()->whereNotNull('next_visit_on')->where('next_visit_on', '<=', now(Insight::TZ)->addDays(14)->toDateString())->count();

        return [
            'kpis' => [
                Insight::kpi('devices', 'Devices looked after', $devices()->count(), link: '/devices'),
                Insight::kpi('fees', 'Contract fees per month', (int) $contracts()->sum('monthly_fee_minor'), 'rands', hint: $contracts()->count().' contracts'),
                Insight::kpi('warranty', 'Warranties ending in 60 days', $warranty, tone: $warranty > 0 ? 'warn' : 'neutral', hint: 'A chance to offer a replacement.'),
                Insight::kpi('visits', 'Visits due in 14 days', $visits, tone: $visits > 0 ? 'warn' : 'neutral'),
            ],
            'series' => ['title' => 'Devices added each week', 'unit' => 'devices', 'points' => Insight::weekly($devices(), 'created_at')],
            'breakdown' => ['title' => 'Devices by kind', 'items' => Insight::byStatus($devices(), ['laptop' => 'Laptops', 'desktop' => 'Desktops', 'printer' => 'Printers', 'router' => 'Routers', 'switch' => 'Switches', 'server' => 'Servers', 'phone' => 'Phones', 'cctv' => 'CCTV'], 'kind')],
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
