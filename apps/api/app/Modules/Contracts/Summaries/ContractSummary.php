<?php

declare(strict_types=1);

namespace App\Modules\Contracts\Summaries;

use App\Modules\Contracts\Services\Contracts;
use App\Support\Http\ProblemException;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;
use Illuminate\Support\Carbon;

/** A contract: decide by, value per year, time left (Sprint 53E, ADR-0146). */
final readonly class ContractSummary implements RecordSummary
{
    public function __construct(private Contracts $contracts) {}

    public function subject(): string
    {
        return 'contract';
    }

    public function owns(): bool
    {
        return true;
    }

    public function figures(string $id): ?array
    {
        try {
            $c = $this->contracts->show($id);
        } catch (ProblemException) {
            return null;
        }
        $today = now(Insight::TZ)->startOfDay();
        $decide = is_string($c['decide_by'] ?? null) ? (int) $today->diffInDays(Carbon::parse($c['decide_by'], Insight::TZ), false) : null;
        $ends = is_string($c['ends_on'] ?? null) ? (int) $today->diffInDays(Carbon::parse($c['ends_on'], Insight::TZ), false) : null;

        return [
            Insight::kpi('decide', $decide !== null && $decide < 0 ? 'Notice date passed' : 'Decide within', $decide !== null ? abs($decide) : null, 'days', $decide !== null && $decide < 0 ? 'bad' : ($decide !== null && $decide <= 30 ? 'warn' : 'neutral'), hint: $decide === null ? 'No end date' : null),
            Insight::kpi('ends', 'Ends in', $ends !== null && $ends >= 0 ? $ends : null, 'days'),
            Insight::kpi('yearly', 'Value per year', is_int($c['yearly_minor'] ?? null) ? $c['yearly_minor'] : null, 'rands'),
        ];
    }
}
