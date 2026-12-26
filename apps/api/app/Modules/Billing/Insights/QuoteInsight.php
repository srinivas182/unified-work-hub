<?php

declare(strict_types=1);

namespace App\Modules\Billing\Insights;

use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Permissions;
use App\Modules\Billing\Services\BillingAccess;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Quotes: out with clients, their value, won in 90 days, waiting for approval (Sprint 53B, ADR-0146). */
final readonly class QuoteInsight implements ModuleInsight
{
    public function __construct(private BillingAccess $access) {}

    public function module(): string
    {
        return 'quotes';
    }

    public function switchKey(): string
    {
        return 'billing';
    }

    public function insights(?string $companyId): array
    {
        $companies = Insight::companies($this->access->companies(Permissions::VIEW), $companyId, 'You can’t see quotes here.');
        $base = fn (): Builder => Quote::query()->whereIn('company_id', $companies);
        $out = $base()->where('status', Quote::SENT);
        $won = $base()->where('status', Quote::ACCEPTED)->where('updated_at', '>=', now()->subDays(90))->count();
        $lost = $base()->where('status', Quote::DECLINED)->where('updated_at', '>=', now()->subDays(90))->count();
        $waiting = $base()->where('status', Quote::AWAITING_APPROVAL)->count();
        $by = $base()->where('issued_on', '>=', now()->subDays(90)->toDateString())->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $words = [Quote::DRAFT => 'Drafts', Quote::AWAITING_APPROVAL => 'Waiting for approval', Quote::APPROVED => 'Approved, not sent', Quote::SENT => 'With the client', Quote::ACCEPTED => 'Accepted', Quote::DECLINED => 'Declined'];

        return [
            'kpis' => [
                Insight::kpi('out', 'With clients now', (clone $out)->count(), link: '/quotes'),
                Insight::kpi('out_value', 'Value with clients', (int) (clone $out)->sum('total_minor'), 'rands'),
                Insight::target(Insight::kpi('win_rate', 'Won (last 90 days)', $won + $lost > 0 ? (int) round($won / ($won + $lost) * 100) : null, 'percent', $won + $lost > 0 && $won / ($won + $lost) < 0.35 ? 'warn' : 'good', hint: "{$won} won, {$lost} declined"), 35),
                Insight::kpi('waiting', 'Waiting for approval', $waiting, tone: $waiting > 0 ? 'warn' : 'neutral', link: '/approvals'),
            ],
            'series' => ['title' => 'Quotes sent each week', 'unit' => 'rands', 'points' => Insight::weeklyRands($base()->whereNotNull('sent_at'), 'sent_at', 'total_minor')],
            'breakdown' => ['title' => 'Last 90 days, by where they stand', 'kind' => 'segments',  'items' => array_values(array_filter(array_map(fn (string $k): array => ['label' => $words[$k], 'value' => (int) ($by[$k] ?? 0)], array_keys($words)), fn (array $i): bool => $i['value'] > 0))],
        ];
    }
}
