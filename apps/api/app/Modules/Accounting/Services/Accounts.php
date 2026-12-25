<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Support\Http\ProblemException;

/**
 * The chart of accounts (Sprint 32A). Accounts the platform posts to (system
 * accounts) can be renamed and renumbered but not archived or moved to
 * another type; any account with postings keeps its type.
 */
final readonly class Accounts
{
    public function __construct(private AuditTrail $audit) {}

    /** @return list<Account> */
    public function list(string $companyId, bool $withArchived = false): array
    {
        return array_values(Account::query()->where('company_id', $companyId)
            ->when(! $withArchived, fn ($q) => $q->whereNull('archived_at'))
            ->orderBy('code')->get()->all());
    }

    public function find(string $id): Account
    {
        return Account::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That account isn’t here.');
    }

    public function system(string $companyId, string $key): Account
    {
        return Account::query()->where('company_id', $companyId)->where('system_key', $key)->first()
            ?? throw new ProblemException(409, 'missing-account', 'An account is missing', "The books need their “{$key}” account. Ask support to restore it.");
    }

    /** Expense claims owed to staff (2370, Sprint 43C): made the first time a claim is approved. */
    public function staffClaims(string $companyId): Account
    {
        $found = Account::query()->where('company_id', $companyId)->where('system_key', 'staff_claims')->first();
        if ($found !== null) {
            return $found;
        }
        $code = '2370';
        while (Account::query()->where('company_id', $companyId)->where('code', $code)->exists()) {
            $code = (string) ((int) $code + 1);
        }

        return Account::query()->create(['company_id' => $companyId, 'code' => $code, 'name' => 'Expense claims owed to staff', 'type' => 'liability', 'subtype' => 'current_liability',
            'system_key' => 'staff_claims', 'description' => 'Approved expense claims until they are paid back.', 'intercompany' => false]);
    }

    /** Payroll deductions owed (2360): books set up before payroll get it the first time it's needed (Sprint 37C). */
    public function payrollDeductions(string $companyId): Account
    {
        $found = Account::query()->where('company_id', $companyId)->where('system_key', 'payroll_deductions')->first();
        if ($found !== null) {
            return $found;
        }
        $code = '2360';
        while (Account::query()->where('company_id', $companyId)->where('code', $code)->exists()) {
            $code = (string) ((int) $code + 1);
        }

        return Account::query()->create(['company_id' => $companyId, 'code' => $code, 'name' => 'Payroll deductions owed', 'type' => 'liability', 'subtype' => 'payroll',
            'system_key' => 'payroll_deductions', 'description' => 'Pension, medical aid and other amounts taken from pay, owed to the funds until paid.', 'intercompany' => false]);
    }

    /** @param  array{code: string, name: string, type: string, subtype: string, description?: string|null, intercompany?: bool}  $data */
    public function create(string $companyId, array $data): Account
    {
        $this->assertSubtype($data['type'], $data['subtype']);
        $this->assertCodeFree($companyId, $data['code'], null);
        $account = Account::query()->create(['company_id' => $companyId, ...$data, 'intercompany' => (bool) ($data['intercompany'] ?? false)]);
        $this->audit->record('accounting.account.created', 'account', $account->id, $companyId, ['after' => ['code' => $account->code, 'name' => $account->name]]);

        return $account;
    }

    /** @param  array{code?: string, name?: string, type?: string, subtype?: string, description?: string|null, intercompany?: bool}  $data */
    public function update(Account $account, array $data, bool $hasPostings): Account
    {
        $type = $data['type'] ?? $account->type;
        $subtype = $data['subtype'] ?? $account->subtype;
        if ($type !== $account->type && ($account->system_key !== null || $hasPostings)) {
            throw new ProblemException(409, 'type-fixed', 'Its type can’t change', $account->system_key !== null
                ? 'The platform posts to this account by itself, so it keeps its type. You can rename it.'
                : 'This account already has amounts in it. Make a new account instead, and move the amounts with a journal.');
        }
        if ($account->system_key !== null && $subtype !== $account->subtype) {
            throw new ProblemException(409, 'type-fixed', 'Its type can’t change', 'The platform posts to this account by itself, so it keeps its type. You can rename it.');
        }
        $this->assertSubtype($type, $subtype);
        if (isset($data['code'])) {
            $this->assertCodeFree($account->company_id, $data['code'], $account->id);
        }
        $before = $account->only(['code', 'name', 'type', 'subtype', 'description', 'intercompany']);
        $account->fill($data)->save();
        $this->audit->record('accounting.account.changed', 'account', $account->id, $account->company_id, ['before' => $before, 'after' => $account->only(array_keys($before))]);

        return $account;
    }

    public function archive(Account $account): Account
    {
        if ($account->system_key !== null) {
            throw new ProblemException(409, 'system-account', 'This one stays', 'The platform posts to this account by itself, so it can’t be archived.');
        }
        $account->fill(['archived_at' => now()])->save();
        $this->audit->record('accounting.account.archived', 'account', $account->id, $account->company_id, ['after' => ['code' => $account->code]]);

        return $account;
    }

    public function restore(Account $account): Account
    {
        $this->assertCodeFree($account->company_id, $account->code, $account->id);
        $account->fill(['archived_at' => null])->save();
        $this->audit->record('accounting.account.restored', 'account', $account->id, $account->company_id, ['after' => ['code' => $account->code]]);

        return $account;
    }

    private function assertSubtype(string $type, string $subtype): void
    {
        if (! in_array($subtype, Account::SUBTYPES[$type] ?? [], true)) {
            throw new ProblemException(422, 'bad-subtype', 'Pick where it belongs', 'That kind of account doesn’t fit this type.');
        }
    }

    private function assertCodeFree(string $companyId, string $code, ?string $except): void
    {
        $taken = Account::query()->where('company_id', $companyId)->where('code', $code)->when($except !== null, fn ($q) => $q->whereKeyNot($except))->first();
        if ($taken !== null) {
            throw new ProblemException(422, 'code-taken', 'That number is taken', "{$taken->name} already uses {$code}. Pick another number.");
        }
    }
}
