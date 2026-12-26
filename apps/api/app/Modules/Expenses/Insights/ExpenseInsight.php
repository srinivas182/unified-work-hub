<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Insights;

use App\Modules\Expenses\Categories;
use App\Modules\Expenses\Models\Claim;
use App\Modules\Expenses\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Expenses: waiting for approval, approved and still to pay, paid this month, by category.
 * People who see every claim get the company's numbers; everyone else gets their own (Sprint 53B, ADR-0146).
 */
final readonly class ExpenseInsight implements ModuleInsight
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function module(): string
    {
        return 'expenses';
    }

    public function switchKey(): string
    {
        return 'expenses';
    }

    public function insights(?string $companyId): array
    {
        $me = (string) ($this->auth->guard()->id() ?? throw new AuthorizationException('Sign in first.'));
        $notGuest = fn (string $c): bool => ! $this->access->isGuestIn($c);
        $all = array_values(array_filter($this->access->companiesWhere(Permissions::VIEW_ALL), $notGuest));
        $own = array_values(array_filter($this->access->companiesWhere(Permissions::CLAIM), $notGuest));
        $companies = Insight::companies([...$all, ...$own], $companyId, 'You can’t see expenses here.');
        $base = function () use ($companies, $all, $me): Builder {
            return Claim::query()->where(function (Builder $w) use ($companies, $all, $me): void {
                $w->whereRaw('false');
                foreach ($companies as $c) {
                    in_array($c, $all, true) ? $w->orWhere('company_id', $c) : $w->orWhere(fn (Builder $o) => $o->where('company_id', $c)->where('claimant_id', $me));
                }
            });
        };
        $month = Insight::startOfMonth()->setTimezone(Insight::TZ)->toDateString();
        $waiting = $base()->where('status', 'submitted');
        $cats = $base()->whereNotIn('status', ['withdrawn', 'declined'])->where('spent_on', '>=', $month)->toBase()
            ->selectRaw('category, sum(amount_minor) as s')->groupBy('category')->orderByDesc('s')->limit(6)->pluck('s', 'category');

        return [
            'kpis' => [
                Insight::kpi('waiting', 'Waiting for approval', (clone $waiting)->count(), tone: 'warn', hint: 'R '.number_format((int) (clone $waiting)->sum('amount_minor') / 100, 0, ',', ' '), link: '/expenses'),
                Insight::kpi('to_pay', 'Approved, still to pay', (int) $base()->where('status', 'approved')->sum('amount_minor'), 'rands'),
                Insight::kpi('paid_month', 'Paid back this month', (int) $base()->where('status', 'paid')->where('paid_on', '>=', $month)->sum('amount_minor'), 'rands', 'good'),
                Insight::kpi('spent_month', 'Claimed this month', (int) $base()->whereNotIn('status', ['withdrawn', 'declined'])->where('spent_on', '>=', $month)->sum('amount_minor'), 'rands'),
            ],
            'series' => ['title' => 'Claimed each week', 'unit' => 'rands', 'points' => Insight::weeklyRands($base()->whereNotIn('status', ['withdrawn', 'declined']), 'spent_on', 'amount_minor', dateOnly: true)],
            'breakdown' => count($cats) > 0 ? ['title' => 'This month, by category', 'format' => 'rands', 'items' => array_values(array_map(fn (string $k, mixed $v): array => ['label' => Categories::label($k), 'value' => (int) round((int) $v / 100)], array_keys($cats->all()), $cats->all()))] : null,
        ];
    }
}
