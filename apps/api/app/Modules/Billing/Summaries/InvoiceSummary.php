<?php

declare(strict_types=1);

namespace App\Modules\Billing\Summaries;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\Invoices;
use App\Support\Http\ProblemException;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;

/** An invoice: total, still owed, due in or late by (Sprint 53E, ADR-0146). */
final readonly class InvoiceSummary implements RecordSummary
{
    public function __construct(private Invoices $invoices) {}

    public function subject(): string
    {
        return 'invoice';
    }

    public function owns(): bool
    {
        return true;
    }

    public function figures(string $id): ?array
    {
        try {
            $i = $this->invoices->find($id);
        } catch (ProblemException) {
            return null;
        }
        $paid = (int) Payment::query()->where('invoice_id', $i->id)->sum('amount_minor');
        $credited = (int) Invoice::query()->where('kind', Invoice::CREDIT_NOTE)->where('status', Invoice::ISSUED)->where('credited_invoice_id', $i->id)->sum('total_minor');
        $owed = max(0, $i->total_minor - $paid - $credited);
        $today = now(Insight::TZ)->startOfDay();
        $days = $i->due_on !== null ? (int) $today->diffInDays($i->due_on, false) : null;
        $issued = $i->status === Invoice::ISSUED && $i->kind === Invoice::INVOICE;

        return [
            Insight::kpi('total', $i->kind === Invoice::CREDIT_NOTE ? 'Credit note total' : 'Invoice total', $i->total_minor, 'rands'),
            Insight::kpi('owed', 'Still owed', $issued ? $owed : null, 'rands', $issued && $owed === 0 ? 'good' : 'neutral', hint: $issued ? ($owed === 0 ? 'Paid in full' : 'R '.number_format(intdiv($paid, 100), 0, ',', ' ').' paid') : 'Not issued yet'),
            Insight::kpi('due', $days !== null && $days < 0 ? 'Late by' : 'Due in', $issued && $owed > 0 && $days !== null ? abs($days) : null, 'days', $issued && $owed > 0 && $days !== null && $days < 0 ? 'bad' : 'neutral'),
        ];
    }
}
