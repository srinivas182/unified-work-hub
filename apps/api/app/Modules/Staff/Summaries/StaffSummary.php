<?php

declare(strict_types=1);

namespace App\Modules\Staff\Summaries;

use App\Modules\Staff\Services\StaffRecords;
use App\Support\Http\ProblemException;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;
use Illuminate\Support\Carbon;

/** A staff record: time with the company, days until they start or leave (Sprint 53E, ADR-0146). */
final readonly class StaffSummary implements RecordSummary
{
    public function __construct(private StaffRecords $records) {}

    public function subject(): string
    {
        return 'staff';
    }

    public function owns(): bool
    {
        return true;
    }

    public function figures(string $id): ?array
    {
        try {
            $r = $this->records->show($id);
        } catch (ProblemException) {
            return null;
        }
        $today = now(Insight::TZ)->startOfDay();
        $start = Carbon::parse((string) $r['start_date'], Insight::TZ);
        $end = is_string($r['end_date'] ?? null) ? Carbon::parse($r['end_date'], Insight::TZ) : null;

        return array_values(array_filter([
            $start->gt($today) ? Insight::kpi('starts', 'Starts in', (int) $today->diffInDays($start), 'days', 'warn') : Insight::kpi('service', 'With the company', round($start->diffInDays($end !== null && $end->lt($today) ? $end : $today) / 365, 1), hint: 'years'),
            $end !== null && $end->gte($today) ? Insight::kpi('leaves', 'Leaves in', (int) $today->diffInDays($end), 'days', 'warn') : null,
        ]));
    }
}
