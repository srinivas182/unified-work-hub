<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Summaries;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Permissions;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;

/** A supplier: spent this year, open orders, still to arrive, invoices to check, on time (Sprint 53E, ADR-0146). */
final readonly class SupplierSummary implements RecordSummary
{
    public function __construct(private Access $access) {}

    public function subject(): string
    {
        return 'supplier';
    }

    public function owns(): bool
    {
        return true;
    }

    public function figures(string $id): ?array
    {
        $companies = array_values(array_filter($this->access->companiesWhere(Permissions::VIEW), fn (string $c): bool => ! $this->access->isGuestIn($c)));
        if ($companies === [] || Supplier::query()->whereKey($id)->doesntExist()) {
            return null;
        }
        $orders = PurchaseOrder::query()->whereIn('company_id', $companies)->where('supplier_id', $id);
        $open = (clone $orders)->whereIn('status', [PurchaseOrder::SENT, PurchaseOrder::PART_RECEIVED]);
        $year = now(Insight::TZ)->startOfYear()->utc();
        $toCheck = SupplierInvoice::query()->whereIn('company_id', $companies)->where('supplier_id', $id)->where('status', SupplierInvoice::TO_CHECK)->count();

        return [
            Insight::kpi('spent_year', 'Ordered this year', (int) (clone $orders)->whereNotIn('status', [PurchaseOrder::DRAFT, PurchaseOrder::CANCELLED])->where('sent_at', '>=', $year)->sum('total_minor'), 'rands'),
            Insight::kpi('open', 'Orders waiting for goods', (clone $open)->count()),
            Insight::kpi('to_arrive', 'Still to arrive', (int) (clone $open)->sum('total_minor') - (int) (clone $open)->sum('received_minor'), 'rands'),
            Insight::kpi('to_check', 'Their invoices to check', $toCheck, tone: $toCheck > 0 ? 'warn' : 'good'),
        ];
    }
}
