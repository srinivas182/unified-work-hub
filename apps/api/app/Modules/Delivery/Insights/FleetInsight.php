<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Insights;

use App\Modules\Delivery\Models\Vehicle;
use App\Modules\Delivery\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Fleet: vehicles, without a driver, papers due in 30 days and already expired, by kind of paper (Sprint 53D, ADR-0146). */
final readonly class FleetInsight implements ModuleInsight
{
    public function __construct(private Access $access) {}

    public function module(): string
    {
        return 'fleet';
    }

    public function switchKey(): string
    {
        return 'delivery';
    }

    public function insights(?string $companyId): array
    {
        $allowed = array_values(array_filter($this->access->companiesWhere(Permissions::DISPATCH), fn (string $c): bool => ! $this->access->isGuestIn($c)));
        $companies = Insight::companies($allowed, $companyId, 'You can’t see the fleet here.');
        $vehicles = fn (): Builder => Vehicle::query()->whereIn('company_id', $companies)->whereNull('archived_at');
        $today = now(Insight::TZ)->toDateString();
        $soon = now(Insight::TZ)->addDays(30)->toDateString();
        $papers = ['disc_expires_on' => 'Licence disc', 'roadworthy_expires_on' => 'Roadworthy', 'service_due_on' => 'Service'];
        $due = [];
        $expired = 0;
        foreach ($papers as $col => $label) {
            $due[] = ['label' => $label, 'value' => $vehicles()->whereBetween($col, [$today, $soon])->count()];
            $expired += $vehicles()->where($col, '<', $today)->count();
        }
        $dueTotal = array_sum(array_column($due, 'value'));

        $timeline = Insight::timeline('Papers due', $vehicles()->get(['registration', 'disc_expires_on', 'roadworthy_expires_on', 'service_due_on'])
            ->flatMap(fn (Vehicle $v): array => array_values(array_filter([
                $v->disc_expires_on !== null && $v->disc_expires_on->lte(now()->addDays(90)) ? [$v->disc_expires_on, $v->registration.': licence disc'] : null,
                $v->roadworthy_expires_on !== null && $v->roadworthy_expires_on->lte(now()->addDays(90)) ? [$v->roadworthy_expires_on, $v->registration.': roadworthy'] : null,
                $v->service_due_on !== null && $v->service_due_on->lte(now()->addDays(90)) ? [$v->service_due_on, $v->registration.': service'] : null,
            ]))));

        return [
            'kpis' => [
                Insight::kpi('vehicles', 'Vehicles', $vehicles()->count(), link: '/fleet'),
                Insight::kpi('no_driver', 'Without a driver', $vehicles()->whereNull('driver_id')->count()),
                Insight::kpi('due', 'Papers due in 30 days', $dueTotal, tone: $dueTotal > 0 ? 'warn' : 'good'),
                Insight::kpi('expired', 'Papers expired', $expired, tone: Insight::zeroIsGood($expired), hint: 'Don’t send these vehicles out'),
            ],
            'series' => null,
            'breakdown' => $dueTotal > 0 ? ['title' => 'Due in 30 days, by paper', 'items' => array_values(array_filter($due, fn (array $i): bool => $i['value'] > 0))] : null,
            'timeline' => $timeline,
        ];
    }
}
