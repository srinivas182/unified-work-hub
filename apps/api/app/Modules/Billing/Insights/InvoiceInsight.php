<?php

declare(strict_types=1);

namespace App\Modules\Billing\Insights;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Permissions;
use App\Modules\Billing\Services\BillingAccess;
use App\Modules\Billing\Services\Receivables;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Invoices: owed to us, late, invoiced and paid this month, and how late (Sprint 53B, ADR-0146). */
final readonly class InvoiceInsight implements ModuleInsight
{
    private const BUCKET_WORDS = ['not_due' => 'Not due yet', 'days_1_30' => '1–30 days late', 'days_31_60' => '31–60 days late', 'days_61_90' => '61–90 days late', 'days_90_plus' => 'Over 90 days late'];

    public function __construct(private BillingAccess $access, private Receivables $receivables) {}

    public function module(): string
    {
        return 'invoices';
    }

    public function switchKey(): string
    {
        return 'billing';
    }

    public function insights(?string $companyId): array
    {
        $companies = Insight::companies($this->access->companies(Permissions::VIEW), $companyId, 'You can’t see invoices here.');
        $buckets = array_fill_keys(array_keys(self::BUCKET_WORDS), 0);
        foreach ($companies as $c) {
            foreach ($this->receivables->board($c)['buckets'] as $k => $v) {
                $buckets[$k] = ($buckets[$k] ?? 0) + $v;
            }
        }
        $owed = array_sum($buckets);
        $late = $owed - $buckets['not_due'];
        $issued = fn (): Builder => Invoice::query()->whereIn('company_id', $companies)->where('kind', Invoice::INVOICE)->where('status', Invoice::ISSUED);
        $month = Insight::startOfMonth()->setTimezone(Insight::TZ)->toDateString();

        return [
            'kpis' => [
                Insight::kpi('owed', 'Owed to you', $owed, 'rands', link: '/invoices'),
                Insight::kpi('late', 'Late', $late, 'rands', $late > 0 ? 'bad' : 'good', hint: $owed > 0 ? (int) round($late / $owed * 100).'% of what’s owed' : null),
                Insight::kpi('invoiced_month', 'Invoiced this month', (int) $issued()->where('issued_on', '>=', $month)->sum('total_minor'), 'rands'),
                Insight::kpi('paid_month', 'Paid to you this month', (int) Payment::query()->whereIn('company_id', $companies)->where('received_on', '>=', $month)->sum('amount_minor'), 'rands', 'good'),
            ],
            'series' => ['title' => 'Invoiced each week', 'unit' => 'rands', 'points' => Insight::weeklyRands($issued(), 'issued_on', 'total_minor', dateOnly: true)],
            'breakdown' => $owed > 0 ? ['title' => 'What’s owed, by how late', 'kind' => 'segments',  'format' => 'rands', 'items' => array_values(array_filter(array_map(fn (string $k): array => ['label' => self::BUCKET_WORDS[$k], 'value' => (int) round($buckets[$k] / 100), 'tone' => match ($k) {
                'not_due' => 'good', 'days_1_30' => 'warn', default => 'bad'
            }], array_keys(self::BUCKET_WORDS)), fn (array $i): bool => $i['value'] > 0))] : null,
        ];
    }
}
