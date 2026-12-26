<?php

declare(strict_types=1);

namespace App\Modules\Leave\Summaries;

use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Services\LeaveDesk;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;

/** A person’s leave this year: days taken, waiting for approval, next leave (Sprint 53E, ADR-0146). */
final readonly class StaffLeaveSummary implements RecordSummary
{
    public function __construct(private LeaveDesk $desk) {}

    public function subject(): string
    {
        return 'staff';
    }

    public function owns(): bool
    {
        return false;
    }

    public function figures(string $id): ?array
    {
        if ($this->desk->seeRecord($id) === null) {
            return null;
        }
        $requests = LeaveRequest::query()->where('staff_record_id', $id);
        $today = now(Insight::TZ)->toDateString();
        $next = (clone $requests)->where('status', LeaveRequest::APPROVED)->where('starts_on', '>', $today)->min('starts_on');

        return [
            Insight::kpi('leave_days', 'Leave taken this year', round((float) (clone $requests)->where('status', LeaveRequest::APPROVED)->where('starts_on', '>=', now(Insight::TZ)->startOfYear()->toDateString())->sum('days'), 1), 'days'),
            Insight::kpi('leave_pending', 'Leave waiting for approval', (clone $requests)->where('status', LeaveRequest::PENDING)->count(), tone: 'warn'),
            Insight::kpi('leave_next', 'Next leave in', is_string($next) ? (int) now(Insight::TZ)->startOfDay()->diffInDays($next) : null, 'days', hint: is_string($next) ? null : 'None booked'),
        ];
    }
}
