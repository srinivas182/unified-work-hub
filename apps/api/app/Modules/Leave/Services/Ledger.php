<?php

declare(strict_types=1);

namespace App\Modules\Leave\Services;

use App\Modules\Leave\Models\Adjustment;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Models\Profile;
use Closure;

/**
 * Loads everyone's leave at once for screens that show many people's
 * balances (Sprint 26D): a handful of queries however big the team, instead
 * of several per person per leave type. Only holds data while `with()` runs,
 * so nothing goes stale after a change.
 */
final class Ledger
{
    /** @var array<string, list<array{type: string, status: string, starts_on: string, days: float}>>|null staff record id => requests */
    private ?array $requests = null;

    /** @var array<string, list<array{type: string, on: string, days: float}>> */
    private array $adjustments = [];

    /** @var array<string, list<int>> staff record id => working days */
    private array $profiles = [];

    /** @var array<string, list<int>> company id => working days */
    private array $settings = [];

    /** @var array<string, list<LeaveType>> company id => active types */
    private array $types = [];

    /**
     * @template T
     *
     * @param  list<string>  $staffIds
     * @param  Closure(): T  $fn
     * @return T
     */
    public function with(string $companyId, array $staffIds, Closure $fn): mixed
    {
        $this->requests = array_fill_keys($staffIds, []);
        $this->adjustments = array_fill_keys($staffIds, []);
        if ($staffIds !== []) {
            foreach (LeaveRequest::query()->whereIn('staff_record_id', $staffIds)->whereIn('status', [LeaveRequest::APPROVED, LeaveRequest::PENDING])
                ->get(['staff_record_id', 'leave_type_id', 'status', 'starts_on', 'days']) as $r) {
                $this->requests[$r->staff_record_id][] = ['type' => $r->leave_type_id, 'status' => $r->status, 'starts_on' => $r->starts_on->toDateString(), 'days' => (float) $r->days];
            }
            foreach (Adjustment::query()->whereIn('staff_record_id', $staffIds)->get(['staff_record_id', 'leave_type_id', 'effective_on', 'days']) as $a) {
                $this->adjustments[$a->staff_record_id][] = ['type' => $a->leave_type_id, 'on' => $a->effective_on->toDateString(), 'days' => (float) $a->days];
            }
            foreach (Profile::query()->whereIn('staff_record_id', $staffIds)->get(['staff_record_id', 'work_days']) as $p) {
                if ($p->work_days !== []) {
                    $this->profiles[$p->staff_record_id] = array_values(array_map('intval', $p->work_days));
                }
            }
        }
        $s = LeaveSetting::query()->where('company_id', $companyId)->first();
        if ($s instanceof LeaveSetting) {
            $this->settings[$companyId] = array_values(array_map('intval', $s->work_days));
        }
        $this->types[$companyId] = array_values(LeaveType::query()->where('company_id', $companyId)->where('active', true)->orderBy('position')->get()->all());

        try {
            return $fn();
        } finally {
            $this->requests = null;
            $this->adjustments = $this->profiles = $this->settings = $this->types = [];
        }
    }

    /** Days of leave in a status, or null when this person isn't loaded. */
    public function used(string $staffId, string $typeId, string $status, ?string $from, ?string $to): ?float
    {
        if ($this->requests === null || ! array_key_exists($staffId, $this->requests)) {
            return null;
        }
        $sum = 0.0;
        foreach ($this->requests[$staffId] as $r) {
            if ($r['type'] === $typeId && $r['status'] === $status && ($from === null || $to === null || ($r['starts_on'] >= $from && $r['starts_on'] <= $to))) {
                $sum += $r['days'];
            }
        }

        return round($sum, 2);
    }

    public function adjusted(string $staffId, string $typeId, string $from, string $to): ?float
    {
        if ($this->requests === null || ! array_key_exists($staffId, $this->adjustments)) {
            return null;
        }
        $sum = 0.0;
        foreach ($this->adjustments[$staffId] as $a) {
            if ($a['type'] === $typeId && $a['on'] >= $from && $a['on'] <= $to) {
                $sum += $a['days'];
            }
        }

        return round($sum, 2);
    }

    /** @return list<int>|null */
    public function workDays(string $companyId, ?string $staffId): ?array
    {
        if ($this->requests === null) {
            return null;
        }
        if ($staffId !== null && isset($this->profiles[$staffId])) {
            return $this->profiles[$staffId];
        }

        return $this->settings[$companyId] ?? null;
    }

    /** @return list<LeaveType>|null */
    public function types(string $companyId): ?array
    {
        return $this->requests === null ? null : ($this->types[$companyId] ?? null);
    }
}
