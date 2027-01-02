<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

use App\Modules\Approvals\Models\ApprovalRule;
use App\Modules\Approvals\Permissions;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Support\Http\ProblemException;
use Illuminate\Support\Collection;

/**
 * Who approves what. The rule that applies is the one with the highest
 * "from" amount the request reaches; then a company's own rule before the
 * group's, and a rule for the exact type before "any type". So a group limit
 * ("quotes from R100 000 need the group owner") always wins over a company's
 * everyday rule for big amounts.
 */
final readonly class ApprovalRules
{
    public function __construct(private ApprovalAccess $access, private AuditTrail $audit) {}

    public function match(string $companyId, string $subjectType, ?int $amount): ?ApprovalRule
    {
        return ApprovalRule::query()->where('active', true)
            ->where(fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id'))
            ->where(fn ($q) => $q->where('subject_type', $subjectType)->orWhereNull('subject_type'))
            ->where(fn ($q) => $amount === null ? $q->whereNull('min_amount') : $q->whereNull('min_amount')->orWhere('min_amount', '<=', $amount))
            ->get()
            ->sort(fn (ApprovalRule $a, ApprovalRule $b): int => [($b->min_amount ?? -1), $b->company_id !== null, $b->subject_type !== null]
                <=> [($a->min_amount ?? -1), $a->company_id !== null, $a->subject_type !== null])
            ->first();
    }

    /** The rule for exactly this type (not "any type") that the amount reaches, if any (Sprint R3). */
    public function matchExactly(string $companyId, string $subjectType, int $amount): ?ApprovalRule
    {
        $rule = $this->match($companyId, $subjectType, $amount);
        if ($rule !== null && $rule->subject_type === $subjectType) {
            return $rule;
        }

        return ApprovalRule::query()->where('active', true)->where('subject_type', $subjectType)
            ->where(fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id'))
            ->where(fn ($q) => $q->whereNull('min_amount')->orWhere('min_amount', '<=', $amount))
            ->orderByDesc('min_amount')->first();
    }

    /** @return Collection<int, ApprovalRule> */
    public function list(): Collection
    {
        $companies = $this->access->companies(Permissions::MANAGE);

        return ApprovalRule::query()->where(fn ($q) => $q->whereIn('company_id', $companies)->orWhereNull('company_id'))
            ->orderByRaw('company_id IS NOT NULL')->orderBy('subject_type')->orderBy('min_amount')->get();
    }

    public function find(string $id): ApprovalRule
    {
        $rule = ApprovalRule::query()->find($id);
        if ($rule === null || ! $this->access->can(Permissions::MANAGE, $rule->company_id)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That approval rule doesn’t exist.');
        }

        return $rule;
    }

    /** @param array<string, mixed> $data */
    public function save(?ApprovalRule $rule, array $data): ApprovalRule
    {
        $companyId = $rule !== null ? $rule->company_id : ($data['company_id'] ?? null);
        $this->access->assertManage($companyId);
        $rule ??= new ApprovalRule(['company_id' => $companyId]);
        $rule->fill([
            'name' => $data['name'],
            'subject_type' => $data['subject_type'] ?? null,
            'min_amount' => $data['min_amount'] ?? null,
            'currency' => $data['currency'] ?? 'ZAR',
            'steps' => $this->steps($data['steps']),
            'quick_approve_limit' => $data['quick_approve_limit'] ?? null,
            'active' => $data['active'] ?? true,
        ])->save();
        $this->audit->record('approvals.rule.saved', 'approval_rule', $rule->id, $rule->company_id, ['after' => ['name' => $rule->name, 'min_amount' => $rule->min_amount, 'steps' => count($rule->steps)]]);

        return $rule;
    }

    public function delete(ApprovalRule $rule): void
    {
        $this->access->assertManage($rule->company_id);
        $rule->delete();
        $this->audit->record('approvals.rule.deleted', 'approval_rule', $rule->id, $rule->company_id, ['before' => ['name' => $rule->name]]);
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @return list<array{name: string, approvers: list<array<string, string>>, mode: string, remind_after_minutes: int, escalate_after_minutes: int, escalate_to: list<array<string, string>>}>
     */
    private function steps(array $steps): array
    {
        $who = fn (array $list): array => array_values(array_map(fn (array $w): array => array_filter([
            'kind' => (string) $w['kind'], 'role' => isset($w['role']) ? (string) $w['role'] : null, 'id' => isset($w['id']) ? (string) $w['id'] : null,
        ], fn (?string $v): bool => $v !== null), $list));
        $out = [];
        foreach ($steps as $i => $step) {
            $remind = (int) ($step['remind_after_minutes'] ?? 240);
            $escalate = (int) ($step['escalate_after_minutes'] ?? 960);
            if ($escalate <= $remind) {
                throw new ProblemException(422, 'bad-step', 'Check the step', 'Escalation must come after the reminder.');
            }
            $out[] = [
                'name' => (string) ($step['name'] ?? 'Step '.($i + 1)),
                'approvers' => $who($step['approvers']),
                'mode' => ($step['mode'] ?? 'any') === 'all' ? 'all' : 'any',
                'remind_after_minutes' => $remind,
                'escalate_after_minutes' => $escalate,
                'escalate_to' => $who($step['escalate_to'] ?? [['kind' => 'role', 'role' => 'group_owner']]),
            ];
        }

        return $out;
    }
}
