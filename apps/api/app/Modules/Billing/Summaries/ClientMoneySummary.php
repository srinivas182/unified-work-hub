<?php

declare(strict_types=1);

namespace App\Modules\Billing\Summaries;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Permissions;
use App\Modules\Billing\Services\BillingAccess;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;

/** A client’s money: owed, late, invoiced this year, quotes with them (Sprint 53E, ADR-0146). */
final readonly class ClientMoneySummary implements RecordSummary
{
    public function __construct(private BillingAccess $access) {}

    public function subject(): string
    {
        return 'client';
    }

    public function owns(): bool
    {
        return false;
    }

    public function figures(string $id): ?array
    {
        $companies = $this->access->companies(Permissions::VIEW);
        if ($companies === []) {
            return null;
        }
        $issued = Invoice::query()->whereIn('company_id', $companies)->where('client_id', $id)->where('status', Invoice::ISSUED);
        $invoices = (clone $issued)->where('kind', Invoice::INVOICE)->get(['id', 'total_minor', 'due_on', 'issued_on']);
        $credits = (clone $issued)->where('kind', Invoice::CREDIT_NOTE)->whereIn('credited_invoice_id', $invoices->modelKeys())->groupBy('credited_invoice_id')->selectRaw('credited_invoice_id, sum(total_minor) as s')->pluck('s', 'credited_invoice_id');
        $paid = Payment::query()->whereIn('invoice_id', $invoices->modelKeys())->groupBy('invoice_id')->selectRaw('invoice_id, sum(amount_minor) as s')->pluck('s', 'invoice_id');
        $owed = 0;
        $late = 0;
        $today = now(Insight::TZ)->startOfDay();
        foreach ($invoices as $i) {
            $left = $i->total_minor - (int) ($credits[$i->id] ?? 0) - (int) ($paid[$i->id] ?? 0);
            if ($left > 0) {
                $owed += $left;
                $late += $i->due_on !== null && $i->due_on->lt($today) ? $left : 0;
            }
        }
        $year = now(Insight::TZ)->startOfYear()->toDateString();

        return [
            Insight::kpi('owed', 'Owes you', $owed, 'rands', $late > 0 ? 'bad' : 'neutral', hint: $late > 0 ? 'R '.number_format(intdiv($late, 100), 0, ',', ' ').' late' : null),
            Insight::kpi('invoiced_year', 'Invoiced this year', (int) $invoices->filter(fn (Invoice $i): bool => $i->issued_on->toDateString() >= $year)->sum('total_minor'), 'rands'),
            Insight::kpi('quotes', 'Quotes with them', (int) Quote::query()->whereIn('company_id', $companies)->where('client_id', $id)->where('status', Quote::SENT)->sum('total_minor'), 'rands'),
        ];
    }
}
