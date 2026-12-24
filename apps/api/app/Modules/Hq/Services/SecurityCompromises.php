<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqSecurityCompromise;
use App\Modules\Hq\Models\HqStaff;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\RequestException;

/**
 * The security-compromise log (Sprint 31D, ADR-0085; runbook in docs/operations/security-compromise.md).
 *
 * Record → tell affected customers (at once, we are their operator) → tell the
 * Regulator on its eServices portal when the data is ours, entering the
 * reference here → contain → close. Closing needs either the Regulator's
 * reference or a written reason it was not needed.
 */
final readonly class SecurityCompromises
{
    public function __construct(private Customers $customers, private HqAudit $audit) {}

    /** @param  array{title: string, found_at: string, what_happened: string, data_kinds: string, group_ids: list<string>, ours: bool, people_estimate: int|null, what_to_do: string|null}  $data */
    public function record(HqStaff $staff, array $data): HqSecurityCompromise
    {
        foreach ($data['group_ids'] as $groupId) {
            if ($this->customers->find($groupId) === null) {
                throw new ProblemException(422, 'unknown-workspace', 'Unknown workspace', 'One of the workspaces isn’t one of ours. Pick them from the search.');
            }
        }
        $c = HqSecurityCompromise::query()->create([...$data, 'status' => 'open', 'recorded_by' => $staff->id]);
        $this->audit->record('hq.security_compromise.recorded', 'security_compromise', $c->id, ['after' => ['title' => $c->title, 'workspaces' => count($c->group_ids)]], $staff);

        return $c;
    }

    /** Email every affected workspace's owners and admins. Safe to press again: owners told twice beats owners not told. */
    public function tellCustomers(HqStaff $staff, string $id): HqSecurityCompromise
    {
        $c = HqSecurityCompromise::query()->findOrFail($id);
        $told = 0;
        $failed = [];
        foreach ($c->group_ids as $groupId) {
            try {
                $this->customers->pushSecurityNotice($groupId, $c->id, [
                    'what_happened' => $c->what_happened, 'data_kinds' => $c->data_kinds, 'found_on' => $c->found_at->toDateString(), 'what_to_do' => $c->what_to_do,
                ]);
                $told++;
            } catch (RequestException) {
                $failed[] = $this->customers->find($groupId)->name ?? $groupId;
            }
        }
        $c->fill(['customers_told_at' => now(), 'customers_told' => $told])->save();
        $this->audit->record('hq.security_compromise.customers_told', 'security_compromise', $c->id, ['after' => ['told' => $told, 'failed' => count($failed)]], $staff);
        if ($failed !== []) {
            throw new ProblemException(502, 'some-not-told', 'Some workspaces weren’t told', 'We couldn’t reach: '.implode(', ', $failed).'. Press Tell customers again in a minute, or phone them.');
        }

        return $c;
    }

    public function regulator(HqStaff $staff, string $id, ?string $reference, ?string $notNeeded): HqSecurityCompromise
    {
        $c = HqSecurityCompromise::query()->findOrFail($id);
        if (($reference === null || $reference === '') === ($notNeeded === null || $notNeeded === '')) {
            throw new ProblemException(422, 'reference-or-reason', 'Reference or reason', 'Enter the eServices reference, or say why the Regulator doesn’t need to be told (for example, the data is a customer’s and they report it).');
        }
        $c->fill($reference !== null && $reference !== ''
            ? ['regulator_ref' => $reference, 'regulator_told_at' => now(), 'regulator_note' => null]
            : ['regulator_ref' => null, 'regulator_told_at' => null, 'regulator_note' => $notNeeded])->save();
        $this->audit->record('hq.security_compromise.regulator', 'security_compromise', $c->id, ['after' => ['reference' => $c->regulator_ref, 'not_needed' => $c->regulator_note !== null]], $staff);

        return $c;
    }

    public function contain(HqStaff $staff, string $id): HqSecurityCompromise
    {
        $c = HqSecurityCompromise::query()->findOrFail($id);
        if ($c->status !== 'open') {
            throw new ProblemException(409, 'not-open', 'Not open', 'This one is already contained or closed.');
        }
        $c->fill(['status' => 'contained', 'contained_at' => now()])->save();
        $this->audit->record('hq.security_compromise.contained', 'security_compromise', $c->id, [], $staff);

        return $c;
    }

    public function close(HqStaff $staff, string $id, string $note): HqSecurityCompromise
    {
        $c = HqSecurityCompromise::query()->findOrFail($id);
        if ($c->status === 'closed') {
            throw new ProblemException(409, 'closed', 'Already closed', 'This one is already closed.');
        }
        if ($c->group_ids !== [] && $c->customers_told_at === null) {
            throw new ProblemException(409, 'tell-customers', 'Tell the customers first', 'Affected workspaces must be told before this can be closed.');
        }
        if ($c->regulator_ref === null && $c->regulator_note === null) {
            throw new ProblemException(409, 'regulator', 'Regulator step missing', 'Enter the Regulator’s reference, or why they don’t need to be told, before closing.');
        }
        $c->fill(['status' => 'closed', 'closed_at' => now(), 'close_note' => $note, 'contained_at' => $c->contained_at ?? now()])->save();
        $this->audit->record('hq.security_compromise.closed', 'security_compromise', $c->id, ['after' => ['note' => $note]], $staff);

        return $c;
    }
}
