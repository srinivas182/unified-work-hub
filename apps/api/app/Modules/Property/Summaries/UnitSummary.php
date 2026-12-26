<?php

declare(strict_types=1);

namespace App\Modules\Property\Summaries;

use App\Modules\Property\Models\Lease;
use App\Modules\Property\Models\Repair;
use App\Modules\Property\Services\Units;
use App\Support\Http\ProblemException;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;

/** A unit: rent, lease ends in, repairs open, spent on repairs this year (Sprint 53E, ADR-0146). */
final readonly class UnitSummary implements RecordSummary
{
    public function __construct(private Units $units) {}

    public function subject(): string
    {
        return 'unit';
    }

    public function owns(): bool
    {
        return true;
    }

    public function figures(string $id): ?array
    {
        try {
            $u = $this->units->find($id);
        } catch (ProblemException) {
            return null;
        }
        $lease = Lease::query()->where('unit_id', $u->id)->where('status', 'active')->orderByDesc('ends_on')->first();
        $ends = $lease !== null ? (int) now(Insight::TZ)->startOfDay()->diffInDays($lease->ends_on, false) : null;
        $repairs = Repair::query()->where('unit_id', $u->id);

        return [
            Insight::kpi('rent', 'Rent per month', $lease?->rent_minor, 'rands', hint: $lease === null ? 'Not let' : null),
            Insight::kpi('lease_ends', 'Lease ends in', $ends, 'days', $ends !== null && $ends <= 60 ? 'warn' : 'neutral'),
            Insight::kpi('repairs', 'Repairs open', $open = (clone $repairs)->whereNotIn('status', ['fixed', 'declined', 'cancelled'])->count(), tone: $open > 0 ? 'warn' : 'good'),
            Insight::kpi('repairs_year', 'Repairs approved this year', (int) (clone $repairs)->whereNotNull('quote_minor')->whereIn('status', ['approved', 'fixed'])->where('decided_at', '>=', now(Insight::TZ)->startOfYear()->utc())->sum('quote_minor'), 'rands'),
        ];
    }
}
