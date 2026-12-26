<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Insights;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseRequest;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Permissions;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Purchases: open orders and what's still to arrive, requests to approve, supplier invoices to check (Sprint 53B, ADR-0146).
 *
 * @phpstan-import-type Insights from ModuleInsight
 */
final readonly class PurchaseInsight implements ModuleInsight
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function module(): string
    {
        return 'purchasing';
    }

    public function switchKey(): string
    {
        return 'purchasing';
    }

    public function insights(?string $companyId): array
    {
        $allowed = array_values(array_filter($this->access->companiesWhere(Permissions::VIEW), fn (string $c): bool => ! $this->access->isGuestIn($c)));
        if ($allowed === [] || ($companyId !== null && ! in_array($companyId, $allowed, true))) {
            return $this->mine($companyId);
        }
        $companies = Insight::companies($allowed, $companyId, 'You can’t see purchases here.');
        $orders = fn (): Builder => PurchaseOrder::query()->whereIn('company_id', $companies);
        $open = $orders()->whereIn('status', [PurchaseOrder::SENT, PurchaseOrder::PART_RECEIVED]);
        $late = (clone $open)->whereNotNull('expected_on')->where('expected_on', '<', now(Insight::TZ)->toDateString())->count();
        $requests = PurchaseRequest::query()->whereIn('company_id', $companies)->where('status', PurchaseRequest::AWAITING_APPROVAL)->count();
        $toCheck = SupplierInvoice::query()->whereIn('company_id', $companies)->where('status', SupplierInvoice::TO_CHECK)->count();
        $by = $orders()->whereNotIn('status', [PurchaseOrder::CANCELLED, PurchaseOrder::CLOSED])->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $words = [PurchaseOrder::DRAFT => 'Drafts', PurchaseOrder::SENT => 'Sent, waiting', PurchaseOrder::PART_RECEIVED => 'Part arrived', PurchaseOrder::RECEIVED => 'All arrived'];

        return [
            'kpis' => [
                Insight::kpi('open', 'Orders waiting for goods', (clone $open)->count(), link: '/purchases'),
                Insight::kpi('to_arrive', 'Still to arrive', (int) (clone $open)->sum('total_minor') - (int) (clone $open)->sum('received_minor'), 'rands'),
                Insight::kpi('late', 'Past the expected date', $late, tone: Insight::zeroIsGood($late)),
                Insight::kpi('requests', 'Requests to approve', $requests, tone: $requests > 0 ? 'warn' : 'neutral', link: '/approvals'),
                Insight::kpi('to_check', 'Supplier invoices to check', $toCheck, tone: $toCheck > 0 ? 'warn' : 'good'),
            ],
            'series' => ['title' => 'Ordered each week', 'unit' => 'rands', 'points' => Insight::weeklyRands($orders()->whereNotNull('sent_at'), 'sent_at', 'total_minor')],
            'breakdown' => ['title' => 'Orders by where they stand', 'items' => array_values(array_filter(array_map(fn (string $k): array => ['label' => $words[$k], 'value' => (int) ($by[$k] ?? 0)], array_keys($words)), fn (array $i): bool => $i['value'] > 0))],
        ];
    }

    /**
     * People who ask to buy but don't see every purchase (a technician): their
     * own requests (Sprint 53G). The 53G walkthrough found their Purchases
     * screen asking for numbers they weren't allowed to see.
     *
     * @return Insights
     */
    private function mine(?string $companyId): array
    {
        $allowed = array_values(array_filter($this->access->companiesWhere(Permissions::REQUEST), fn (string $c): bool => ! $this->access->isGuestIn($c)));
        $companies = Insight::companies($allowed, $companyId, 'You can’t see purchases here.');
        $me = (string) ($this->auth->guard()->id() ?? throw new \LogicException('Not signed in.'));
        $mine = fn (): Builder => PurchaseRequest::query()->whereIn('company_id', $companies)->where('requested_by', $me);
        $waiting = $mine()->where('status', PurchaseRequest::AWAITING_APPROVAL)->count();
        $month = Insight::startOfMonth();

        return [
            'kpis' => [
                Insight::kpi('waiting', 'My requests waiting for a yes', $waiting, tone: $waiting > 0 ? 'warn' : 'neutral'),
                Insight::kpi('approved', 'Approved this month', $mine()->whereIn('status', [PurchaseRequest::APPROVED, PurchaseRequest::ORDERED])->where('decided_at', '>=', $month)->count(), tone: 'good'),
                Insight::kpi('declined', 'Turned down this month', $mine()->where('status', PurchaseRequest::DECLINED)->where('decided_at', '>=', $month)->count()),
            ],
            'series' => null,
            'breakdown' => null,
        ];
    }
}
