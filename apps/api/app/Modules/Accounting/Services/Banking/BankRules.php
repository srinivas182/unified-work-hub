<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Banking;

use App\Modules\Accounting\Models\BankRule;
use App\Modules\Accounting\Services\Accounts;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Support\Http\ProblemException;

/** Rules for bank lines that come every month (Sprint 33B). */
final readonly class BankRules
{
    public function __construct(private Accounts $accounts, private AuditTrail $audit) {}

    /** @return list<BankRule> */
    public function list(string $companyId): array
    {
        return array_values(BankRule::query()->where('company_id', $companyId)->orderByDesc('times_used')->orderBy('name')->get()->all());
    }

    public function find(string $id): BankRule
    {
        return BankRule::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That rule isn’t here.');
    }

    /** @param array{name: string, contains: string, direction: string, min_minor?: int|null, max_minor?: int|null, account_id: string, vat?: bool, auto?: bool} $data */
    public function create(string $companyId, array $data, ?string $userId): BankRule
    {
        $this->assertAccount($companyId, $data['account_id']);
        $rule = BankRule::query()->create(['company_id' => $companyId, ...$data, 'created_by' => $userId]);
        $this->audit->record('accounting.bank_rule.created', 'bank_rule', $rule->id, changes: ['after' => ['contains' => $rule->contains]], companyId: $companyId);

        return $rule;
    }

    /** @param array{name?: string, contains?: string, direction?: string, min_minor?: int|null, max_minor?: int|null, account_id?: string, vat?: bool, auto?: bool} $data */
    public function update(BankRule $rule, array $data): BankRule
    {
        if (isset($data['account_id'])) {
            $this->assertAccount($rule->company_id, $data['account_id']);
        }
        $rule->update($data);
        $this->audit->record('accounting.bank_rule.changed', 'bank_rule', $rule->id, changes: ['after' => $data], companyId: $rule->company_id);

        return $rule;
    }

    public function delete(BankRule $rule): void
    {
        $this->audit->record('accounting.bank_rule.removed', 'bank_rule', $rule->id, changes: ['before' => ['contains' => $rule->contains]], companyId: $rule->company_id);
        $rule->delete();
    }

    private function assertAccount(string $companyId, string $accountId): void
    {
        $account = $this->accounts->find($accountId);
        if ($account->company_id !== $companyId || $account->archived_at !== null || $account->subtype === 'bank') {
            throw new ProblemException(422, 'bad-account', 'Pick another account', 'Choose an open account in these books that isn’t a bank account. Moves between banks match as transfers.');
        }
    }
}
