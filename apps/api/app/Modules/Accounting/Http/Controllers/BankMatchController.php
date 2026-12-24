<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\BankLine;
use App\Modules\Accounting\Models\BankRule;
use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Accounts;
use App\Modules\Accounting\Services\Banking\BankRules;
use App\Modules\Accounting\Services\Banking\BankStatements;
use App\Modules\Accounting\Services\Banking\Matcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Matching bank lines and the rules behind it (Sprint 33B). */
final readonly class BankMatchController
{
    public function __construct(private Matcher $matcher, private BankStatements $bank, private BankRules $rules, private Accounts $accounts, private AccountingAccess $access) {}

    /** @response array{data: list<array<string, mixed>>} */
    public function suggestions(string $line): JsonResponse
    {
        $model = $this->bank->findLine($line);
        $this->access->assert(Permissions::VIEW, $model->company_id, 'You can’t see this company’s books.');

        return response()->json(['data' => $this->matcher->suggestOne($model)]);
    }

    public function match(Request $request, string $line): JsonResponse
    {
        $model = $this->bank->findLine($line);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can match bank lines.');
        $data = $request->validate([
            'type' => ['required', Rule::in(['existing', 'invoice', 'supplier_invoice', 'account', 'rule', 'transfer'])],
            'ref' => ['nullable', 'uuid', 'required_unless:type,account'],
            'account_id' => ['nullable', 'uuid', 'required_if:type,account'],
            'vat' => ['sometimes', 'boolean'],
            'memo' => ['nullable', 'string', 'max:200'],
            'rule' => ['nullable', 'array'],
            'rule.contains' => ['required_with:rule', 'string', 'min:3', 'max:80'],
            'rule.name' => ['nullable', 'string', 'max:80'],
        ]);
        /** @var array{type: string, ref?: string|null, account_id?: string|null, vat?: bool, memo?: string|null, rule?: array{contains: string, name?: string|null}|null} $data */
        $matched = $this->matcher->match($model, $data, $this->access->userId());

        return response()->json(['data' => ['id' => $matched->id, 'status' => $matched->status, 'entry_id' => $matched->entry_id, 'match_type' => $matched->match_type]]);
    }

    public function unmatch(string $line): JsonResponse
    {
        $model = $this->bank->findLine($line);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can change bank lines.');
        $line = $this->matcher->unmatch($model, $this->access->userId());

        return response()->json(['data' => ['id' => $line->id, 'status' => $line->status]]);
    }

    /** Match every line whose best suggestion is sure, in one press. */
    public function matchSure(string $bankAccount): JsonResponse
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can match bank lines.');
        $lines = array_values(BankLine::query()->where('bank_account_id', $model->id)->where('status', 'new')->orderBy('date')->limit(500)->get()->all());

        return response()->json(['data' => ['matched' => $this->matcher->matchSure($model, $lines, $this->access->userId())]]);
    }

    /** @response array{data: list<array<string, mixed>>} */
    public function rules(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);
        $this->access->assert(Permissions::VIEW, (string) $data['company_id'], 'You can’t see this company’s books.');

        return response()->json(['data' => array_map($this->presentRule(...), $this->rules->list((string) $data['company_id']))]);
    }

    public function storeRule(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], ...self::ruleRules(true)]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::MANAGE, $company, 'Only people who manage the books can add rules.');
        unset($data['company_id']);
        /** @var array{name: string, contains: string, direction: string, min_minor?: int|null, max_minor?: int|null, account_id: string, vat?: bool, auto?: bool} $data */
        $rule = $this->rules->create($company, $data, $this->access->userId());

        return response()->json(['data' => $this->presentRule($rule)], 201);
    }

    public function updateRule(Request $request, string $rule): JsonResponse
    {
        $model = $this->rules->find($rule);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can change rules.');
        /** @var array{name?: string, contains?: string, direction?: string, min_minor?: int|null, max_minor?: int|null, account_id?: string, vat?: bool, auto?: bool} $data */
        $data = $request->validate(self::ruleRules(false));

        return response()->json(['data' => $this->presentRule($this->rules->update($model, $data))]);
    }

    public function destroyRule(string $rule): JsonResponse
    {
        $model = $this->rules->find($rule);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can remove rules.');
        $this->rules->delete($model);

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private static function ruleRules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'min:2', 'max:80'],
            'contains' => [$req, 'string', 'min:3', 'max:80'],
            'direction' => [$req, Rule::in(['in', 'out', 'any'])],
            'min_minor' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'max_minor' => ['nullable', 'integer', 'min:0', 'max:100000000000', 'gte:min_minor'],
            'account_id' => [$req, 'uuid'],
            'vat' => ['sometimes', 'boolean'],
            'auto' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    private function presentRule(BankRule $r): array
    {
        $account = $this->accounts->find($r->account_id);

        return ['id' => $r->id, 'name' => $r->name, 'contains' => $r->contains, 'direction' => $r->direction, 'min_minor' => $r->min_minor, 'max_minor' => $r->max_minor,
            'account' => ['id' => $account->id, 'code' => $account->code, 'name' => $account->name], 'vat' => $r->vat, 'auto' => $r->auto, 'times_used' => $r->times_used];
    }
}
