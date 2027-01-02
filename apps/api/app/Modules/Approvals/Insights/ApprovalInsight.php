<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Insights;

use App\Modules\Approvals\Models\ApprovalRequest;
use App\Modules\Approvals\Services\ApprovalAccess;
use App\Modules\Approvals\Services\ApprovalQuery;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Approvals: waiting for me, waiting in all, the oldest wait, approved this month (Sprint 53A, ADR-0146). */
final readonly class ApprovalInsight implements ModuleInsight
{
    public function __construct(private ApprovalAccess $access, private ApprovalQuery $query) {}

    public function module(): string
    {
        return 'approvals';
    }

    public function switchKey(): string
    {
        return 'approvals';
    }

    public function insights(?string $companyId): array
    {
        $base = fn (): Builder => $this->access->visible(ApprovalRequest::query())->when($companyId !== null, fn (Builder $q) => $q->where('company_id', $companyId));
        $pending = $base()->where('status', 'pending');
        $oldest = (clone $pending)->min('created_at');
        $days = $oldest !== null ? round(Carbon::parse((string) $oldest)->diffInHours(now()) / 24, 1) : null;
        $kinds = (clone $pending)->toBase()->selectRaw('subject_type, count(*) as n')->groupBy('subject_type')->pluck('n', 'subject_type');
        $words = ['quote' => 'Quotes', 'purchase' => 'Purchases', 'leave' => 'Leave', 'expense' => 'Expenses', 'invoice' => 'Invoices', 'job' => 'Jobs', 'payroll' => 'Payroll', 'contract' => 'Contracts', 'supplier_payment' => 'Supplier payments'];

        return [
            'kpis' => [
                Insight::kpi('mine', 'Waiting for you', $this->query->waitingCountIn($companyId), tone: 'warn', link: '/approvals'),
                Insight::kpi('pending', 'Waiting in all', (clone $pending)->count()),
                Insight::kpi('oldest', 'Longest wait', $days, 'days', $days !== null && $days > 2 ? 'bad' : 'good'),
                Insight::kpi('approved_month', 'Approved this month', $base()->where('status', 'approved')->where('decided_at', '>=', Insight::startOfMonth())->count(), tone: 'good'),
            ],
            'series' => ['title' => 'Decisions each week', 'unit' => 'decisions', 'points' => Insight::weekly($base()->whereNotNull('decided_at'), 'decided_at')],
            'breakdown' => ['title' => 'Waiting, by kind', 'items' => array_values(array_map(fn (string $k, mixed $n): array => ['label' => $words[$k] ?? ucfirst(str_replace('_', ' ', $k)), 'value' => (int) $n], array_keys($kinds->all()), $kinds->all()))],
        ];
    }
}
