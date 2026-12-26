<?php

declare(strict_types=1);

namespace App\Modules\Billing\Summaries;

use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Services\Quotes;
use App\Support\Http\ProblemException;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;

/** A quote: value, valid for, days with the client (Sprint 53E, ADR-0146). */
final readonly class QuoteSummary implements RecordSummary
{
    public function __construct(private Quotes $quotes) {}

    public function subject(): string
    {
        return 'quote';
    }

    public function owns(): bool
    {
        return true;
    }

    public function figures(string $id): ?array
    {
        try {
            $q = $this->quotes->find($id);
        } catch (ProblemException) {
            return null;
        }
        $today = now(Insight::TZ)->startOfDay();
        $valid = $q->valid_until !== null ? (int) $today->diffInDays($q->valid_until, false) : null;

        return [
            Insight::kpi('total', 'Quote total', $q->total_minor, 'rands', hint: 'Including VAT where charged'),
            Insight::kpi('valid', $valid !== null && $valid < 0 ? 'Expired' : 'Valid for', $valid !== null ? abs($valid) : null, 'days', $valid !== null && $valid < 0 ? 'bad' : ($valid !== null && $valid <= 3 && $q->status === Quote::SENT ? 'warn' : 'neutral'), hint: $valid === null ? 'No end date' : null),
            Insight::kpi('waiting', 'With the client for', $q->status === Quote::SENT && $q->sent_at !== null ? (int) $q->sent_at->diffInDays(now()) : null, 'days', hint: $q->status === Quote::SENT ? null : 'Not with the client'),
        ];
    }
}
