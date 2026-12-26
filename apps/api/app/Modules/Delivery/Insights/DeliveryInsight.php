<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Insights;

use App\Modules\Delivery\Models\Stop;
use App\Modules\Delivery\Models\Vehicle;
use App\Modules\Delivery\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;

/** Delivery: stops today, done, failed, on time, and fleet papers due. Drivers see their own stops (Sprint 53C, ADR-0146). */
final readonly class DeliveryInsight implements ModuleInsight
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function module(): string
    {
        return 'delivery';
    }

    public function switchKey(): string
    {
        return 'delivery';
    }

    public function insights(?string $companyId): array
    {
        $dispatch = $this->allowed([Permissions::DISPATCH]);
        $companies = Insight::companies([...$dispatch, ...$this->allowed([Permissions::DRIVE])], $companyId, 'You can’t see deliveries here.');
        $me = (string) $this->auth->guard()->id();
        $base = function () use ($companies, $dispatch, $me): Builder {
            return Stop::query()->where(function (Builder $w) use ($companies, $dispatch, $me): void {
                $w->whereRaw('false');
                foreach ($companies as $c) {
                    in_array($c, $dispatch, true) ? $w->orWhere('company_id', $c) : $w->orWhere(fn (Builder $o) => $o->where('company_id', $c)->where('driver_id', $me));
                }
            });
        };
        $today = now(Insight::TZ)->toDateString();
        $todayStops = fn (): Builder => $base()->where('run_date', $today);
        $finished = $base()->whereIn('status', ['done', 'failed'])->where('run_date', '>=', now(Insight::TZ)->subDays(30)->toDateString());
        $done30 = (clone $finished)->where('status', 'done')->count();
        $all30 = (clone $finished)->count();
        $papers = Vehicle::query()->whereIn('company_id', array_values(array_intersect($companies, $dispatch)))->whereNull('archived_at')
            ->where(fn (Builder $q) => $q->where('disc_expires_on', '<=', now(Insight::TZ)->addDays(30)->toDateString())->orWhere('roadworthy_expires_on', '<=', now(Insight::TZ)->addDays(30)->toDateString())->orWhere('service_due_on', '<=', now(Insight::TZ)->addDays(30)->toDateString()))->count();

        return [
            'kpis' => [
                Insight::kpi('today', 'Stops today', $todayStops()->count(), link: '/delivery'),
                Insight::kpi('left', 'Still to do today', $todayStops()->whereNotIn('status', ['done', 'failed'])->count(), tone: 'warn'),
                Insight::target(Insight::kpi('success', 'Delivered first time (30 days)', $all30 > 0 ? (int) round($done30 / $all30 * 100) : null, 'percent', $all30 > 0 && $done30 / $all30 < 0.95 ? 'warn' : 'good', hint: $all30 > 0 ? ($all30 - $done30).' failed' : null), 95),
                // Drivers see their own run; vehicle papers are for dispatchers only.
                array_intersect($companies, $dispatch) !== []
                    ? Insight::kpi('papers', 'Vehicle papers due in 30 days', $papers, tone: Insight::zeroIsGood($papers), hint: 'Licence disc, roadworthy or service')
                    : Insight::kpi('mine_done', 'I delivered this week', $base()->where('status', 'done')->where('run_date', '>=', now(Insight::TZ)->startOfWeek()->toDateString())->count(), tone: 'good'),
            ],
            'series' => ['title' => 'Stops delivered each week', 'unit' => 'stops', 'points' => Insight::weekly($base()->where('status', 'done'), 'run_date', dateOnly: true)],
            'breakdown' => ['title' => 'Today, by where they stand', 'kind' => 'segments',  'items' => Insight::byStatus($todayStops(), ['pending' => 'To do', 'arrived' => 'Driver there', 'done' => 'Delivered', 'failed' => 'Couldn’t deliver'])],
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
