<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Http\Controllers;

use App\Modules\Approvals\Http\Presenters\ApprovalPresenter;
use App\Modules\Approvals\Permissions;
use App\Modules\Approvals\Services\ApprovalAccess;
use App\Modules\Approvals\Services\ApprovalRules;
use App\Modules\Approvals\Services\Approvers;
use App\Modules\Identity\Contracts\People;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Who approves what. */
final readonly class ApprovalRuleController
{
    public function __construct(
        private ApprovalRules $rules,
        private ApprovalAccess $access,
        private ApprovalPresenter $presenter,
        private Approvers $approvers,
        private People $people,
    ) {}

    /** @response array{data: list<array<string, mixed>>, can_manage_group: bool} */
    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->rules->list()->map($this->presenter->rule(...))->values(), 'can_manage_group' => $this->access->can(Permissions::MANAGE, null)]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->presenter->rule($this->rules->save(null, $this->input($request)))], 201);
    }

    public function update(Request $request, string $rule): JsonResponse
    {
        return response()->json(['data' => $this->presenter->rule($this->rules->save($this->rules->find($rule), $this->input($request)))]);
    }

    public function destroy(string $rule): Response
    {
        $this->rules->delete($this->rules->find($rule));

        return response()->noContent();
    }

    /**
     * "Who would approve a R185 000 quote at Ekasi?": the rule that applies and the people at each step.
     *
     * @response array{data: array{rule: array<string, mixed>|null, steps: list<array{name: string, people: list<string>}>}}
     */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'subject_type' => ['required', 'in:'.implode(',', Permissions::SUBJECT_TYPES)],
            'amount' => ['nullable', 'integer', 'min:0'],
        ]);
        $this->access->assertManage($data['company_id']);
        $rule = $this->rules->match($data['company_id'], $data['subject_type'], isset($data['amount']) ? (int) $data['amount'] : null);
        $steps = $rule !== null ? $rule->steps : [['name' => 'Company owner', 'approvers' => [['kind' => 'role', 'role' => 'company_owner']]]];
        $out = [];
        foreach ($steps as $step) {
            $ids = $this->approvers->resolve($step['approvers'], $data['company_id']);
            $out[] = ['name' => $step['name'], 'people' => array_values($this->people->names($ids))];
        }

        return response()->json(['data' => ['rule' => $rule !== null ? $this->presenter->rule($rule) : null, 'steps' => $out]]);
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        $who = ['kind' => ['required', 'in:role,user'], 'role' => ['required_if:kind,role', 'string', 'max:40'], 'id' => ['required_if:kind,user', 'uuid']];

        return $request->validate([
            'company_id' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:80'],
            'subject_type' => ['nullable', 'in:'.implode(',', Permissions::SUBJECT_TYPES)],
            'min_amount' => ['nullable', 'integer', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'steps' => ['required', 'array', 'min:1', 'max:6'],
            'steps.*.name' => ['required', 'string', 'max:60'],
            'steps.*.mode' => ['nullable', 'in:any,all'],
            'steps.*.approvers' => ['required', 'array', 'min:1', 'max:10'],
            'steps.*.approvers.*.kind' => $who['kind'],
            'steps.*.approvers.*.role' => ['required_if:steps.*.approvers.*.kind,role', 'string', 'max:40'],
            'steps.*.approvers.*.id' => ['required_if:steps.*.approvers.*.kind,user', 'uuid'],
            'steps.*.remind_after_minutes' => ['nullable', 'integer', 'min:15', 'max:100000'],
            'steps.*.escalate_after_minutes' => ['nullable', 'integer', 'min:30', 'max:200000'],
            'steps.*.escalate_to' => ['nullable', 'array', 'max:5'],
            'steps.*.escalate_to.*.kind' => $who['kind'],
            'steps.*.escalate_to.*.role' => ['required_if:steps.*.escalate_to.*.kind,role', 'string', 'max:40'],
            'steps.*.escalate_to.*.id' => ['required_if:steps.*.escalate_to.*.kind,user', 'uuid'],
            'quick_approve_limit' => ['nullable', 'integer', 'min:0'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }
}
