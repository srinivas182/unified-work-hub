<?php

declare(strict_types=1);

namespace App\Modules\Leave\Services;

use App\Modules\Leave\Models\Adjustment;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Staff\Contracts\StaffRef;
use App\Support\Dates\SaDate;
use Illuminate\Support\Carbon;

/**
 * What someone has left of each leave type today (Sprint 26A, ADR-0063),
 * by the type's rule: cycles counted from their start date, monthly earning,
 * carry-over with a use-by date, the first-six-months sick rule, and service
 * minimums. Taken = approved leave; booked = waiting for approval.
 */
final readonly class Balances
{
    public function __construct(private Calendar $calendar, private Ledger $ledger) {}

    /** @return array<string, mixed> */
    public function forType(StaffRef $s, LeaveType $t, ?Carbon $asOf = null): array
    {
        $asOf = ($asOf ?? SaDate::today())->copy()->startOfDay();
        $start = Carbon::parse($s->startDate)->startOfDay();
        $base = ['type_id' => $t->id, 'kind' => $t->kind, 'name' => $t->name, 'color' => $t->color, 'paid' => $t->paid, 'counts' => $t->counts];
        if (in_array($t->kind, ['parental', 'unpaid'], true) || ($t->weeks_per_cycle === null && $t->days_per_cycle === null)) {
            return $base + ['tracked' => false, 'taken' => $this->used($s, $t, null, null, LeaveRequest::APPROVED), 'note' => $this->untrackedNote($t)];
        }
        $workDays = $this->calendar->workDays($s->companyId, $s->id);
        $perWeek = count($workDays);
        $full = $t->weeks_per_cycle !== null ? round($t->weeks_per_cycle * $perWeek, 2) : (float) $t->days_per_cycle;
        [$cycleStart, $cycleEnd] = $this->cycle($start, $t->cycle_months, $asOf);

        // Service minimums (family responsibility: after 4 months, 4+ days a week).
        if ($t->min_service_months !== null && $asOf->lt($start->copy()->addMonthsNoOverflow($t->min_service_months))) {
            return $base + ['tracked' => true, 'available' => 0.0, 'entitlement' => $full, 'earned' => 0.0, 'carried' => 0.0, 'taken' => 0.0, 'booked' => 0.0,
                'cycle' => [$cycleStart->toDateString(), $cycleEnd->toDateString()],
                'note' => 'Available from '.$start->copy()->addMonthsNoOverflow($t->min_service_months)->format('j M Y').', after '.$t->min_service_months.' months.'];
        }
        if ($t->kind === 'family' && $perWeek < 4) {
            return $base + ['tracked' => true, 'available' => 0.0, 'entitlement' => 0.0, 'earned' => 0.0, 'carried' => 0.0, 'taken' => 0.0, 'booked' => 0.0,
                'cycle' => [$cycleStart->toDateString(), $cycleEnd->toDateString()], 'note' => 'For people who work at least 4 days a week.'];
        }

        $note = null;
        $next = null;
        if ($t->kind === 'sick' && $asOf->lt($start->copy()->addMonthsNoOverflow(6))) {
            // First six months: one day for every 26 days worked.
            $worked = $this->calendar->workedDays($s->companyId, $workDays, $start, $asOf);
            $earned = (float) intdiv($worked, 26);
            $note = 'In the first 6 months: 1 day for every 26 days worked ('.$worked.' so far). All '.$this->fmt($full).' days from '.$start->copy()->addMonthsNoOverflow(6)->format('j M Y').'.';
        } elseif ($t->accrual === 'monthly') {
            $months = min($t->cycle_months, (int) floor($cycleStart->diffInMonths($asOf)));
            $earned = round($full / $t->cycle_months * $months, 2);
            if ($months < $t->cycle_months) {
                $next = ['date' => $cycleStart->copy()->addMonthsNoOverflow($months + 1)->toDateString(), 'days' => round($full / $t->cycle_months, 2)];
            }
        } else {
            $earned = $full;
        }

        // Carried from the last cycle: what was left of it, up to the cap, until the use-by date.
        $carried = 0.0;
        $useBy = null;
        if ($t->carry_over && $cycleStart->gt($start)) {
            $prevStart = $cycleStart->copy()->subMonthsNoOverflow($t->cycle_months);
            $left = $full - $this->used($s, $t, $prevStart, $cycleStart->copy()->subDay(), LeaveRequest::APPROVED) + $this->adjusted($s, $t, $prevStart, $cycleStart->copy()->subDay());
            $left = max(0.0, $t->carry_max !== null ? min($left, $t->carry_max) : $left);
            $useBy = $cycleStart->copy()->addMonthsNoOverflow($t->carry_months)->subDay();
            $carried = $asOf->lte($useBy) ? round($left, 2) : 0.0;
        }

        $taken = $this->used($s, $t, $cycleStart, $cycleEnd, LeaveRequest::APPROVED);
        $booked = $this->used($s, $t, $cycleStart, $cycleEnd, LeaveRequest::PENDING);
        $adjusted = $this->adjusted($s, $t, $cycleStart, $cycleEnd);
        $available = round($earned + $carried + $adjusted - $taken, 2);

        return $base + ['tracked' => true, 'available' => $available, 'entitlement' => $full, 'earned' => $earned, 'carried' => $carried,
            'carried_use_by' => $carried > 0 && $useBy !== null ? $useBy->toDateString() : null, 'adjusted' => $adjusted, 'taken' => $taken, 'booked' => $booked,
            'cycle' => [$cycleStart->toDateString(), $cycleEnd->toDateString()], 'next_earning' => $next, 'note' => $note];
    }

    /**
     * Every active type for someone.
     *
     * @return list<array<string, mixed>>
     */
    public function all(StaffRef $s, ?Carbon $asOf = null): array
    {
        $types = $this->ledger->types($s->companyId) ?? LeaveType::query()->where('company_id', $s->companyId)->where('active', true)->orderBy('position')->get()->all();

        return array_values(array_map(fn (LeaveType $t): array => $this->forType($s, $t, $asOf), $types));
    }

    /** @return array{0: Carbon, 1: Carbon} the cycle (from the start date, every N months) that holds a date */
    public function cycle(Carbon $start, int $months, Carbon $asOf): array
    {
        $months = max(1, $months);
        $n = $asOf->lt($start) ? 0 : intdiv((int) floor($start->diffInMonths($asOf)), $months);
        $from = $start->copy()->addMonthsNoOverflow($n * $months);
        if ($from->gt($asOf) && $n > 0) {
            $from = $start->copy()->addMonthsNoOverflow(($n - 1) * $months);
        }

        return [$from, $from->copy()->addMonthsNoOverflow($months)->subDay()];
    }

    private function used(StaffRef $s, LeaveType $t, ?Carbon $from, ?Carbon $to, string $status): float
    {
        $loaded = $this->ledger->used($s->id, $t->id, $status, $from?->toDateString(), $to?->toDateString());
        if ($loaded !== null) {
            return $loaded;
        }
        $q = LeaveRequest::query()->where('staff_record_id', $s->id)->where('leave_type_id', $t->id)->where('status', $status);
        if ($from !== null && $to !== null) {
            $q->whereBetween('starts_on', [$from->toDateString(), $to->toDateString()]);
        }

        return round((float) $q->sum('days'), 2);
    }

    private function adjusted(StaffRef $s, LeaveType $t, Carbon $from, Carbon $to): float
    {
        $loaded = $this->ledger->adjusted($s->id, $t->id, $from->toDateString(), $to->toDateString());
        if ($loaded !== null) {
            return $loaded;
        }

        return round((float) Adjustment::query()->where('staff_record_id', $s->id)->where('leave_type_id', $t->id)
            ->whereBetween('effective_on', [$from->toDateString(), $to->toDateString()])->sum('days'), 2);
    }

    private function untrackedNote(LeaveType $t): string
    {
        return match ($t->kind) {
            'parental' => 'Up to 4 months and 10 days around a birth or adoption, shared between the parents.'.($t->paid ? '' : ' Paid by UIF, not the company.'),
            'unpaid' => 'Agreed with your manager; not paid.',
            default => '',
        };
    }

    private function fmt(float $d): string
    {
        return rtrim(rtrim(number_format($d, 2, '.', ''), '0'), '.');
    }
}
