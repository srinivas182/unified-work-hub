<?php

declare(strict_types=1);

namespace App\Modules\Contracts\Insights;

use App\Modules\Contracts\Models\Contract;
use App\Modules\Contracts\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Contracts: active, ending in 90 days, notice to give in 30 days, yearly value (Sprint 53B, ADR-0146). */
final readonly class ContractInsight implements ModuleInsight
{
    public function __construct(private Access $access) {}

    public function module(): string
    {
        return 'contracts';
    }

    public function switchKey(): string
    {
        return 'contracts';
    }

    public function insights(?string $companyId): array
    {
        $allowed = array_values(array_filter($this->access->companiesWhere(Permissions::VIEW), fn (string $c): bool => ! $this->access->isGuestIn($c)));
        $companies = Insight::companies($allowed, $companyId, 'You can’t see contracts here.');
        $active = fn (): Builder => Contract::query()->whereIn('company_id', $companies)->where('status', 'active');
        $today = now(Insight::TZ)->startOfDay();
        $ending = $active()->whereNotNull('ends_on')->whereBetween('ends_on', [$today->toDateString(), $today->copy()->addDays(90)->toDateString()])->count();
        $notice = $active()->whereNotNull('ends_on')->where('ends_on', '>=', $today->toDateString())
            ->whereRaw("ends_on - (notice_days * interval '1 day') <= ?", [$today->copy()->addDays(30)->toDateString()])->count();
        $yearly = (int) $active()->whereNotNull('value_minor')->toBase()->selectRaw("coalesce(sum(case value_period when 'month' then value_minor * 12 when 'year' then value_minor else 0 end), 0) as v")->value('v');
        $by = $active()->toBase()->selectRaw('party_kind, count(*) as n')->groupBy('party_kind')->pluck('n', 'party_kind');
        $words = ['client' => 'With clients', 'supplier' => 'With suppliers', 'other' => 'Other'];

        $timeline = Insight::timeline('Notice dates coming up', $active()->whereNotNull('ends_on')->where('ends_on', '>=', $today->toDateString())->get(['title', 'ends_on', 'notice_days'])
            ->filter(fn (Contract $c): bool => $c->ends_on !== null && $c->ends_on->copy()->subDays($c->notice_days)->lte($today->copy()->addDays(120)))
            ->map(fn (Contract $c): array => [$c->ends_on?->copy()->subDays($c->notice_days) ?? $today, $c->title]));

        return [
            'kpis' => [
                Insight::kpi('active', 'Active contracts', $active()->count(), link: '/contracts'),
                Insight::kpi('ending', 'Ending in 90 days', $ending, tone: $ending > 0 ? 'warn' : 'neutral'),
                Insight::kpi('notice', 'Notice due or overdue', $notice, tone: Insight::zeroIsGood($notice), hint: 'Notice date passed or within 30 days: renew or end.'),
                Insight::kpi('yearly', 'Value per year', $yearly, 'rands', hint: 'Monthly and yearly contracts'),
            ],
            'series' => null,
            'breakdown' => ['title' => 'Active, by who they’re with', 'items' => array_values(array_filter(array_map(fn (string $k): array => ['label' => $words[$k], 'value' => (int) ($by[$k] ?? 0)], array_keys($words)), fn (array $i): bool => $i['value'] > 0))],
            'timeline' => $timeline,
        ];
    }
}
