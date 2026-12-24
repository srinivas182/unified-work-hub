<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Accounts;
use App\Modules\Accounting\Services\Books;
use App\Modules\Accounting\Services\Ledger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The chart of accounts (Sprint 32A). */
final readonly class AccountController
{
    public function __construct(private Accounts $accounts, private Books $books, private AccountingAccess $access, private Ledger $ledger) {}

    /** @response array{data: list<array<string, mixed>>} */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'archived' => ['sometimes', 'boolean']]);
        $this->access->assert(Permissions::VIEW, (string) $data['company_id'], 'You can’t see this company’s books.');

        return response()->json(['data' => array_map(self::present(...), $this->accounts->list((string) $data['company_id'], (bool) ($data['archived'] ?? false)))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            ...self::rules(true),
        ]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::MANAGE, $company, 'Only people who manage the books can add accounts.');
        $this->books->get($company);
        unset($data['company_id']);
        /** @var array{code: string, name: string, type: string, subtype: string, description?: string|null, intercompany?: bool} $data */
        $account = $this->accounts->create($company, $data);

        return response()->json(['data' => self::present($account)], 201);
    }

    public function update(Request $request, string $account): JsonResponse
    {
        $model = $this->accounts->find($account);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can change accounts.');
        /** @var array{code?: string, name?: string, type?: string, subtype?: string, description?: string|null, intercompany?: bool} $data */
        $data = $request->validate(self::rules(false));

        return response()->json(['data' => self::present($this->accounts->update($model, $data, $this->ledger->hasPostings($model->id)))]);
    }

    public function archive(string $account): JsonResponse
    {
        $model = $this->accounts->find($account);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can archive accounts.');

        return response()->json(['data' => self::present($this->accounts->archive($model))]);
    }

    public function restore(string $account): JsonResponse
    {
        $model = $this->accounts->find($account);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can restore accounts.');

        return response()->json(['data' => self::present($this->accounts->restore($model))]);
    }

    /** @return array<string, mixed> */
    private static function rules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'code' => [$req, 'string', 'regex:/^[0-9A-Za-z][0-9A-Za-z.\-]{0,9}$/'],
            'name' => [$req, 'string', 'min:2', 'max:80'],
            'type' => [$req, Rule::in(Account::TYPES)],
            'subtype' => [$req, 'string', 'max:24'],
            'description' => ['sometimes', 'nullable', 'string', 'max:300'],
            'intercompany' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    public static function present(Account $a): array
    {
        return [
            'id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type, 'subtype' => $a->subtype,
            'system' => $a->system_key !== null, 'system_key' => $a->system_key, 'description' => $a->description,
            'intercompany' => $a->intercompany, 'archived' => $a->archived_at !== null,
        ];
    }
}
