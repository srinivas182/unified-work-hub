<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Http\Presenters;

use App\Modules\Approvals\Models\ApprovalRequest;
use App\Modules\Approvals\Models\ApprovalRule;
use App\Modules\Approvals\Models\Decision;
use App\Modules\Approvals\Services\Money;
use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Contracts\Jobs;

final readonly class ApprovalPresenter
{
    public function __construct(private People $people, private Jobs $jobs) {}

    /**
     * @param  iterable<ApprovalRequest>  $requests
     * @return list<array<string, mixed>>
     */
    public function list(iterable $requests, string $me): array
    {
        $requests = collect($requests);
        $names = $this->people->names(array_values(array_unique(array_map(fn (ApprovalRequest $r): string => $r->requested_by, $requests->all()))));

        return array_values(array_map(fn (ApprovalRequest $r): array => $this->summary($r, $me, $names), $requests->all()));
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    public function summary(ApprovalRequest $r, string $me, array $names = []): array
    {
        $names = $names !== [] ? $names : $this->people->names([$r->requested_by]);
        $mine = $r->status === 'pending' && $r->decisions->contains(fn (Decision $d): bool => $d->approver_id === $me && $d->status === 'waiting' && $d->step === $r->current_step);

        return [
            'id' => $r->id,
            'company_id' => $r->company_id,
            'subject_type' => $r->subject_type,
            'title' => $r->title,
            'amount' => $r->amount,
            'currency' => $r->currency,
            'amount_text' => Money::format($r->amount, $r->currency),
            'status' => $r->status,
            'step' => $r->current_step,
            'step_name' => $r->steps[$r->current_step]['name'] ?? null,
            'steps_total' => count($r->steps),
            'requested_by' => ['id' => $r->requested_by, 'name' => $names[$r->requested_by] ?? null],
            'job_id' => $r->job_id,
            // What asked for it, so the page can link back (a quote, a purchase request).
            'source' => $r->source_module !== null && $r->source_module !== 'work' && $r->source_id !== null ? ['module' => $r->source_module, 'id' => $r->source_id] : null,
            'waiting_for_me' => $mine,
            'created_at' => $r->created_at->toIso8601String(),
            'decided_at' => $r->decided_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(ApprovalRequest $r, string $me): array
    {
        $decisions = $r->decisions->sortBy([['step', 'asc'], ['created_at', 'asc']]);
        $names = $this->people->names([...array_values(array_map(fn (Decision $d): string => $d->approver_id, $decisions->all())),
            ...array_values(array_filter(array_map(fn (Decision $d): ?string => $d->covering_for, $decisions->all()))), $r->requested_by]);
        $job = $r->job_id !== null ? $this->jobs->find($r->job_id) : null;
        $steps = [];
        foreach ($r->steps as $i => $step) {
            $steps[] = [
                'name' => $step['name'],
                'mode' => $step['mode'],
                'state' => match (true) {
                    $r->status === 'rejected' && $decisions->contains(fn (Decision $d): bool => $d->step === $i && $d->status === 'rejected') => 'rejected',
                    $i < $r->current_step || ($i === $r->current_step && $r->status === 'approved') => 'approved',
                    $i === $r->current_step && $r->status === 'pending' => 'waiting',
                    default => 'later',
                },
                'people' => $decisions->where('step', $i)->map(fn (Decision $d): array => [
                    'id' => $d->approver_id,
                    'name' => $names[$d->approver_id] ?? null,
                    'status' => $d->status,
                    'channel' => $d->channel,
                    'comment' => $d->comment,
                    'escalated_to' => $d->escalated_to,
                    // ADR-0171: deciding for someone who's away.
                    'covering_for' => $d->covering_for !== null ? ($names[$d->covering_for] ?? 'a colleague') : null,
                    'decided_at' => $d->decided_at?->toIso8601String(),
                ])->values()->all(),
            ];
        }

        return $this->summary($r, $me, $names) + [
            'details' => $r->details,
            'job' => $job?->toArray(),
            'steps' => $steps,
            'can_cancel' => $r->status === 'pending' && $r->requested_by === $me,
        ];
    }

    /** @return array<string, mixed> */
    public function rule(ApprovalRule $rule): array
    {
        $ids = [];
        foreach ($rule->steps as $step) {
            foreach ([...$step['approvers'], ...$step['escalate_to']] as $who) {
                if (($who['kind'] ?? '') === 'user') {
                    $ids[] = (string) $who['id'];
                }
            }
        }
        $names = $this->people->names($ids);
        $named = fn (array $list): array => array_map(fn (array $w): array => ($w['kind'] ?? '') === 'user' ? $w + ['name' => $names[$w['id']] ?? null] : $w, $list);

        return [
            'id' => $rule->id,
            'company_id' => $rule->company_id,
            'name' => $rule->name,
            'subject_type' => $rule->subject_type,
            'min_amount' => $rule->min_amount,
            'currency' => $rule->currency,
            'steps' => array_map(fn (array $s): array => ['approvers' => $named($s['approvers']), 'escalate_to' => $named($s['escalate_to'])] + $s, $rule->steps),
            'quick_approve_limit' => $rule->quick_approve_limit,
            'active' => $rule->active,
        ];
    }

    /**
     * What the person with the link sees (no other approvers' names or comments).
     *
     * @return array<string, mixed>
     */
    public function quick(ApprovalRequest $r, Decision $d): array
    {
        $names = $this->people->names([$r->requested_by, $d->approver_id]);

        return [
            'title' => $r->title,
            'subject_type' => $r->subject_type,
            'amount_text' => Money::format($r->amount, $r->currency),
            'details' => $r->details,
            'requested_by' => $names[$r->requested_by] ?? null,
            'approver' => $names[$d->approver_id] ?? null,
            'step_name' => $r->steps[$d->step]['name'] ?? null,
            'step' => $d->step + 1,
            'steps_total' => count($r->steps),
            'requested_at' => $r->created_at->toIso8601String(),
        ];
    }
}
