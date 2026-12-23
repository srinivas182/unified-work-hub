<?php

declare(strict_types=1);

namespace App\Modules\Leave\Services;

use App\Modules\Leave\Models\ClosedDay;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\Profile;
use Illuminate\Support\Carbon;

/**
 * Which days count as leave for someone: their working days, minus public
 * holidays and the company's days off (Sprint 26A).
 */
final readonly class Calendar
{
    public function __construct(private Policies $policies, private Ledger $ledger) {}

    /** @return list<int> ISO weekdays the person works (1 = Monday) */
    public function workDays(string $companyId, ?string $staffRecordId): array
    {
        $loaded = $this->ledger->workDays($companyId, $staffRecordId);
        if ($loaded !== null) {
            return $loaded;
        }
        if ($staffRecordId !== null) {
            $p = Profile::query()->where('staff_record_id', $staffRecordId)->first();
            if ($p instanceof Profile && $p->work_days !== []) {
                return array_values(array_map('intval', $p->work_days));
            }
        }
        $s = LeaveSetting::query()->where('company_id', $companyId)->first() ?? $this->policies->ensure($companyId);

        return array_values(array_map('intval', $s->work_days));
    }

    /** @return array<string, string> date => why it isn't a working day (public holiday or company day off) */
    public function daysOff(string $companyId, Carbon $from, Carbon $to): array
    {
        $out = [];
        for ($y = $from->year; $y <= $to->year; $y++) {
            foreach (Holidays::southAfrica($y) as $d => $name) {
                $out[$d] = 'Public holiday: '.$name;
            }
        }
        foreach (ClosedDay::query()->where('company_id', $companyId)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get() as $c) {
            $out[$c->date->toDateString()] = 'Company day off: '.$c->name;
        }

        return $out;
    }

    /**
     * Counts leave days between two dates (inclusive), with half days at either end.
     *
     * @param  list<int>  $workDays
     * @return array{days: float, excluded: list<array{date: string, reason: string}>}
     */
    public function count(string $companyId, array $workDays, string $counts, Carbon $from, Carbon $to, bool $startHalf = false, bool $endHalf = false): array
    {
        $off = $this->daysOff($companyId, $from, $to);
        $days = 0.0;
        $excluded = [];
        $counted = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $key = $d->toDateString();
            if ($counts === 'working' && ! in_array($d->isoWeekday(), $workDays, true)) {
                continue;
            }
            if ($counts === 'working' && isset($off[$key])) {
                $excluded[] = ['date' => $key, 'reason' => $off[$key]];

                continue;
            }
            $counted[] = $key;
            $days += 1;
        }
        if ($counted !== []) {
            if ($startHalf && $counted[0] === $from->toDateString()) {
                $days -= 0.5;
            }
            if ($endHalf && end($counted) === $to->toDateString() && ($counted[0] !== $to->toDateString() || ! $startHalf)) {
                $days -= 0.5;
            }
        }

        return ['days' => max(0.0, $days), 'excluded' => $excluded];
    }

    /**
     * Working days from one date up to (not including) another, for the first-six-months sick leave rule.
     *
     * @param  list<int>  $workDays
     */
    public function workedDays(string $companyId, array $workDays, Carbon $from, Carbon $to): int
    {
        if ($to->lte($from)) {
            return 0;
        }

        return (int) $this->count($companyId, $workDays, 'working', $from, $to->copy()->subDay())['days'];
    }
}
