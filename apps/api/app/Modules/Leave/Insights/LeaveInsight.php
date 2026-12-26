<?php

declare(strict_types=1);

namespace App\Modules\Leave\Insights;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Permissions;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Leave: away today, waiting for approval, days taken this year, by type.
 * Leave managers see the company; everyone else sees their own leave (Sprint 53C, ADR-0146).
 */
final readonly class LeaveInsight implements ModuleInsight
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function module(): string
    {
        return 'leave';
    }

    public function switchKey(): string
    {
        return 'leave';
    }

    public function insights(?string $companyId): array
    {
        $manage = $this->allowed([Permissions::MANAGE]);
        // Every member can ask for leave; members are the people who can see work in the company.
        $member = $this->allowed(['work.job.view']);
        $companies = Insight::companies([...$manage, ...$member], $companyId, 'You can’t see leave here.');
        $me = (string) $this->auth->guard()->id();
        $base = function () use ($companies, $manage, $me): Builder {
            return LeaveRequest::query()->where(function (Builder $w) use ($companies, $manage, $me): void {
                $w->whereRaw('false');
                foreach ($companies as $c) {
                    in_array($c, $manage, true) ? $w->orWhere('company_id', $c) : $w->orWhere(fn (Builder $o) => $o->where('company_id', $c)->where('user_id', $me));
                }
            });
        };
        $today = now(Insight::TZ)->toDateString();
        $yearStart = now(Insight::TZ)->startOfYear()->toDateString();
        $approved = fn (): Builder => $base()->where('status', LeaveRequest::APPROVED);
        $types = LeaveType::query()->whereIn('company_id', $companies)->pluck('name', 'id');
        $byType = $approved()->where('starts_on', '>=', $yearStart)->toBase()->selectRaw('leave_type_id, sum(days) as d')->groupBy('leave_type_id')->orderByDesc('d')->limit(6)->pluck('d', 'leave_type_id');

        return [
            'kpis' => [
                Insight::kpi('away', 'Away today', $approved()->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)->count(), link: '/leave'),
                Insight::kpi('pending', 'Waiting for approval', $base()->where('status', LeaveRequest::PENDING)->count(), tone: 'warn', link: '/approvals'),
                Insight::kpi('soon', 'Starting in the next 14 days', $approved()->whereBetween('starts_on', [now(Insight::TZ)->addDay()->toDateString(), now(Insight::TZ)->addDays(14)->toDateString()])->count()),
                Insight::kpi('days_year', 'Days taken this year', round((float) $approved()->where('starts_on', '>=', $yearStart)->sum('days'), 1), 'days'),
            ],
            'series' => ['title' => 'Days of leave starting each week', 'unit' => 'days', 'points' => Insight::weekly($approved(), 'starts_on', sum: 'days', dateOnly: true)],
            'breakdown' => count($byType) > 0 ? ['title' => 'This year, by type (days)', 'kind' => 'segments',  'items' => array_values(array_map(fn (string $k, mixed $d): array => ['label' => (string) ($types[$k] ?? 'Other'), 'value' => round((float) $d, 1)], array_keys($byType->all()), $byType->all()))] : null,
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
