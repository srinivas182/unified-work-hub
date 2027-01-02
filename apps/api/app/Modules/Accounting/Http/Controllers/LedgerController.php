<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Accounts;
use App\Modules\Accounting\Services\GroupBooks;
use App\Modules\Accounting\Services\Ledger;
use App\Support\Dates\SaDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The trial balance and each account's ledger (Sprint 32B). */
final readonly class LedgerController
{
    public function __construct(private Ledger $ledger, private Accounts $accounts, private AccountingAccess $access) {}

    /** @response array{data: array{as_at: string, year_from: string, rows: list<array<string, mixed>>, debit_minor: int, credit_minor: int, balanced: bool}} */
    public function trialBalance(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'as_at' => ['sometimes', 'nullable', 'date']]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::VIEW, $company, 'You can’t see this company’s books.');
        $tb = $this->ledger->trialBalance($company, (string) ($data['as_at'] ?? SaDate::todayImmutable()->toDateString()));

        return response()->json(['data' => [
            'as_at' => $tb['as_at'], 'year_from' => $tb['year_from'],
            'rows' => array_map(static fn (array $r): array => [
                'account_id' => $r['account']->id, 'code' => $r['account']->code, 'name' => $r['account']->name, 'type' => $r['account']->type,
                'debit_minor' => $r['debit'], 'credit_minor' => $r['credit'],
            ], $tb['rows']),
            'debit_minor' => $tb['debit'], 'credit_minor' => $tb['credit'], 'balanced' => $tb['debit'] === $tb['credit'],
        ]]);
    }

    /**
     * Every company's books side by side, and the loans between them checked (Sprint 32D).
     *
     * @response array{data: array{as_at: string, companies: list<array<string, mixed>>, between: array{owed_to: int, owed_by: int, difference: int}}}
     */
    public function group(Request $request, GroupBooks $group): JsonResponse
    {
        $data = $request->validate(['as_at' => ['sometimes', 'nullable', 'date']]);

        return response()->json(['data' => $group->summary((string) ($data['as_at'] ?? SaDate::todayImmutable()->toDateString()))]);
    }

    /** @response array{data: array<string, mixed>} */
    public function account(Request $request, string $account): JsonResponse
    {
        $model = $this->accounts->find($account);
        $this->access->assert(Permissions::VIEW, $model->company_id, 'You can’t see this company’s books.');
        $data = $request->validate(['from' => ['sometimes', 'nullable', 'date'], 'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from']]);
        $to = (string) ($data['to'] ?? SaDate::todayImmutable()->toDateString());
        $from = (string) ($data['from'] ?? CarbonImmutable::parse($to)->startOfMonth()->subMonths(2)->toDateString());
        $r = $this->ledger->accountLines($model, $from, $to);

        return response()->json(['data' => [
            'account' => AccountController::present($model), 'from' => $from, 'to' => $to,
            'opening_minor' => $r['opening'], 'closing_minor' => $r['closing'],
            'lines' => array_map(static fn (array $x): array => [
                'entry_id' => $x['entry']->id, 'number' => $x['entry']->number, 'date' => $x['line']->date->toDateString(), 'kind' => $x['entry']->kind,
                'memo' => $x['line']->description ?? $x['entry']->memo, 'debit_minor' => $x['line']->debit_minor, 'credit_minor' => $x['line']->credit_minor,
                'balance_minor' => $x['balance'], 'source_type' => $x['entry']->source_type, 'source_id' => $x['entry']->source_id,
            ], $r['lines']),
        ]]);
    }
}
