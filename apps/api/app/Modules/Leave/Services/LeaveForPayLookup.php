<?php

declare(strict_types=1);

namespace App\Modules\Leave\Services;

use App\Modules\Leave\Contracts\LeaveForPay;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use Carbon\CarbonImmutable;

/**
 * Leave in a pay period (Sprint 38C): weekdays that aren't public holidays,
 * counted only where the leave overlaps the period, with half days at the
 * start or end of a request.
 */
final readonly class LeaveForPayLookup implements LeaveForPay
{
    public function inPeriod(string $staffRecordId, string $from, string $to): array
    {
        $requests = LeaveRequest::query()->where('staff_record_id', $staffRecordId)->whereIn('status', ['approved', 'pending'])
            ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->get();
        $types = LeaveType::query()->whereIn('id', $requests->pluck('leave_type_id'))->get()->keyBy('id');
        $unpaid = 0.0;
        $waiting = 0.0;
        $paid = [];
        foreach ($requests as $r) {
            $days = self::days($r, $from, $to);
            if ($days <= 0) {
                continue;
            }
            if ($r->status === 'pending') {
                $waiting += $days;

                continue;
            }
            $type = $types[$r->leave_type_id] ?? null;
            if ($type !== null && ! $type->paid) {
                $unpaid += $days;
            } else {
                $name = $type->name ?? 'Leave';
                $paid[$name] = ($paid[$name] ?? 0) + $days;
            }
        }

        return ['unpaid' => $unpaid, 'paid' => array_values(array_map(static fn (string $n, float $d): array => ['name' => $n, 'days' => $d], array_keys($paid), $paid)),
            'waiting' => $waiting];
    }

    private static function days(LeaveRequest $r, string $from, string $to): float
    {
        $start = CarbonImmutable::parse(max($from, $r->starts_on->toDateString()));
        $end = CarbonImmutable::parse(min($to, $r->ends_on->toDateString()));
        $holidays = [];
        foreach (range($start->year, $end->year) as $y) {
            $holidays += Holidays::southAfrica($y);
        }
        $days = 0.0;
        for ($d = $start; $d->lte($end); $d = $d->addDay()) {
            if ($d->isWeekend() || isset($holidays[$d->toDateString()])) {
                continue;
            }
            $half = ($r->start_half && $d->toDateString() === $r->starts_on->toDateString()) || ($r->end_half && $d->toDateString() === $r->ends_on->toDateString());
            $days += $half ? 0.5 : 1.0;
        }

        return $days;
    }
}
