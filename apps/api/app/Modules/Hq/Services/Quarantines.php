<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqQuarantine;
use App\Modules\Hq\Models\HqStaff;
use App\Support\Http\ProblemException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Quarantining a workspace (Sprint 31C, ADR-0084): read-only for its people,
 * background work and sending held, messages still coming in. One HQ person
 * asks with the reason and evidence; a different person approves; anyone
 * with the right can lift it with a note. Every step is audited and kept.
 */
final readonly class Quarantines
{
    public function __construct(private Customers $customers, private HqAudit $audit) {}

    public function request(HqStaff $staff, string $groupId, string $reason, string $evidence, string $message): HqQuarantine
    {
        if ($this->customers->find($groupId) === null) {
            throw new ProblemException(404, 'not-found', 'Not found', 'No customer with this id.');
        }
        try {
            // A savepoint, so a clash leaves any surrounding transaction usable.
            $q = DB::transaction(fn (): HqQuarantine => HqQuarantine::create(['group_id' => $groupId, 'status' => 'requested', 'reason' => $reason, 'evidence' => $evidence,
                'message' => $message, 'requested_by' => $staff->id, 'requested_at' => now()]));
        } catch (UniqueConstraintViolationException) {
            throw new ProblemException(409, 'already-open', 'Already in hand', 'This workspace already has a quarantine asked for or in place.');
        }
        $this->audit->record('hq.quarantine.requested', 'customer', $groupId, ['after' => ['quarantine' => $q->id, 'reason' => $reason]], $staff);

        return $q;
    }

    /** The second person: applies it in the cell, which tells the owners. */
    public function approve(HqStaff $staff, string $id): HqQuarantine
    {
        $q = HqQuarantine::query()->findOrFail($id);
        if ($q->status !== 'requested') {
            throw new ProblemException(409, 'not-waiting', 'Not waiting for approval', 'This quarantine isn’t waiting for approval.');
        }
        if ($q->requested_by === $staff->id) {
            throw new ProblemException(403, 'second-person', 'Needs someone else', 'Someone other than the person who asked has to approve a quarantine.');
        }
        $this->customers->setStatus($q->group_id, 'quarantined', 'Quarantine '.$q->id, $q->message);
        $q->forceFill(['status' => 'active', 'approved_by' => $staff->id, 'approved_at' => now()])->save();
        $this->audit->record('hq.quarantine.approved', 'customer', $q->group_id, ['after' => ['quarantine' => $q->id]], $staff);

        return $q;
    }

    public function cancel(HqStaff $staff, string $id): HqQuarantine
    {
        $q = HqQuarantine::query()->findOrFail($id);
        if ($q->status !== 'requested') {
            throw new ProblemException(409, 'not-waiting', 'Not waiting for approval', 'Only a request that’s still waiting can be withdrawn.');
        }
        $q->forceFill(['status' => 'cancelled', 'released_by' => $staff->id, 'released_at' => now()])->save();
        $this->audit->record('hq.quarantine.cancelled', 'customer', $q->group_id, ['after' => ['quarantine' => $q->id]], $staff);

        return $q;
    }

    /** Lifting is one person, with a note: it gives access back, it doesn't take it away. */
    public function release(HqStaff $staff, string $id, string $note): HqQuarantine
    {
        $q = HqQuarantine::query()->findOrFail($id);
        if ($q->status !== 'active') {
            throw new ProblemException(409, 'not-active', 'Not in place', 'This quarantine isn’t in place.');
        }
        $this->customers->setStatus($q->group_id, 'active', 'Quarantine '.$q->id.' lifted');
        $q->forceFill(['status' => 'released', 'released_by' => $staff->id, 'release_note' => $note, 'released_at' => now()])->save();
        $this->audit->record('hq.quarantine.released', 'customer', $q->group_id, ['after' => ['quarantine' => $q->id, 'note' => $note]], $staff);

        return $q;
    }

    public function openFor(string $groupId): ?HqQuarantine
    {
        return HqQuarantine::query()->where('group_id', $groupId)->whereIn('status', ['requested', 'active'])->first();
    }
}
