<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Book;
use App\Modules\Accounting\Models\Budget;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Budgets against actuals (Sprint 35B, ADR-0097). A budget covers one
 * financial year, month by month, for income and cost accounts. It can start
 * from last year's actual figures (with a percentage up or down) or empty.
 */
final readonly class Budgets
{
    public function __construct(private Ledger $ledger, private AuditTrail $audit) {}

    /** @return list<Budget> */
    public function list(string $companyId): array
    {
        return array_values(Budget::query()->where('company_id', $companyId)->orderByDesc('year_from')->get()->all());
    }

    public function find(string $id): Budget
    {
        return Budget::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That budget isn’t here.');
    }

    /** Make the budget for the financial year containing a date, from last year's actuals (±%) or empty. */
    public function create(Book $book, string $date, string $start, int $percent, ?string $userId): Budget
    {
        [$from] = Books::yearOf($book, CarbonImmutable::parse($date));
        if (Budget::query()->where('company_id', $book->company_id)->where('year_from', $from->toDateString())->exists()) {
            throw new ProblemException(409, 'budget-exists', 'There’s already a budget', 'This year already has a budget. Open it to change the amounts.');
        }

        return DB::transaction(function () use ($book, $from, $start, $percent, $userId): Budget {
            $budget = Budget::query()->create(['company_id' => $book->company_id, 'year_from' => $from->toDateString(),
                'name' => 'Budget for the year ending '.$from->addYear()->subDay()->format('j F Y'), 'created_by' => $userId]);
            if ($start === 'last_year') {
                $rows = [];
                $accounts = $this->plAccounts($book->company_id);
                for ($m = 1; $m <= 12; $m++) {
                    $mFrom = $from->subYear()->addMonthsNoOverflow($m - 1);
                    $totals = $this->ledger->totals($book->company_id, $mFrom->toDateString(), $mFrom->endOfMonth()->toDateString());
                    foreach ($accounts as $a) {
                        $t = $totals[$a->id] ?? null;
                        if ($t === null) {
                            continue;
                        }
                        $amount = ($a->type === 'income' ? $t['credit'] - $t['debit'] : $t['debit'] - $t['credit']);
                        $amount = intdiv($amount * (100 + $percent) + 50, 100);
                        if ($amount !== 0) {
                            $rows[] = $this->row($budget, $a->id, $m, $amount);
                        }
                    }
                }
                foreach (array_chunk($rows, 500) as $chunk) {
                    DB::table('acc_budget_lines')->insert($chunk);
                }
            }
            $this->audit->record('accounting.budget.created', 'budget', $budget->id, changes: ['after' => ['year_from' => $from->toDateString(), 'start' => $start, 'percent' => $percent]], companyId: $book->company_id);

            return $budget;
        });
    }

    /**
     * The budget as a grid: one row per income and cost account, twelve months.
     *
     * @return array{id: string, name: string, year_from: string, months: list<string>, rows: list<array{account_id: string, code: string, name: string, type: string, subtype: string, amounts: list<int>, total_minor: int}>}
     */
    public function grid(Budget $budget): array
    {
        $amounts = DB::table('acc_budget_lines')->where('budget_id', $budget->id)->get(['account_id', 'month', 'amount_minor']);
        $by = [];
        foreach ($amounts as $l) {
            $by[(string) $l->account_id][(int) $l->month] = (int) $l->amount_minor;
        }
        $from = CarbonImmutable::parse($budget->year_from->toDateString());
        $rows = [];
        foreach ($this->plAccounts($budget->company_id) as $a) {
            $list = [];
            for ($m = 1; $m <= 12; $m++) {
                $list[] = $by[$a->id][$m] ?? 0;
            }
            $rows[] = ['account_id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type, 'subtype' => $a->subtype, 'amounts' => $list, 'total_minor' => array_sum($list)];
        }

        return ['id' => $budget->id, 'name' => $budget->name, 'year_from' => $from->toDateString(),
            'months' => array_map(static fn (int $i): string => $from->addMonthsNoOverflow($i)->format('M Y'), range(0, 11)), 'rows' => $rows];
    }

    /**
     * Set one account's twelve months (or spread a year's amount evenly).
     *
     * @param  list<int>|null  $amounts
     */
    public function setRow(Budget $budget, string $accountId, ?array $amounts, ?int $yearTotal): void
    {
        $account = Account::query()->find($accountId);
        if ($account === null || $account->company_id !== $budget->company_id || ! in_array($account->type, ['income', 'expense'], true)) {
            throw new ProblemException(422, 'bad-account', 'Pick an income or cost account', 'Budgets are for income and cost accounts.');
        }
        if ($amounts === null) {
            $total = (int) $yearTotal;
            $base = intdiv($total, 12);
            $amounts = array_fill(0, 12, $base);
            $amounts[11] += $total - $base * 12; // the last month takes the cents left over
        }
        DB::transaction(function () use ($budget, $accountId, $amounts): void {
            DB::table('acc_budget_lines')->where('budget_id', $budget->id)->where('account_id', $accountId)->delete();
            $rows = [];
            foreach ($amounts as $i => $amount) {
                if ($amount !== 0) {
                    $rows[] = $this->row($budget, $accountId, $i + 1, $amount);
                }
            }
            if ($rows !== []) {
                DB::table('acc_budget_lines')->insert($rows);
            }
        });
        $this->audit->record('accounting.budget.changed', 'budget', $budget->id, changes: ['after' => ['account' => $account->code.' '.$account->name, 'year_minor' => array_sum($amounts)]],
            companyId: $budget->company_id);
    }

    public function delete(Budget $budget): void
    {
        $this->audit->record('accounting.budget.removed', 'budget', $budget->id, changes: ['before' => ['year_from' => $budget->year_from->toDateString()]], companyId: $budget->company_id);
        $budget->delete();
    }

    /**
     * Budget against actual for months of the budget's year (1–12, inclusive).
     *
     * @return array{from: string, to: string, rows: list<array{account_id: string, code: string, name: string, type: string, budget_minor: int, actual_minor: int, difference_minor: int, better: bool}>, income: array{budget: int, actual: int}, costs: array{budget: int, actual: int}, profit: array{budget: int, actual: int}}
     */
    public function compare(Budget $budget, int $fromMonth, int $toMonth): array
    {
        $grid = $this->grid($budget);
        $start = CarbonImmutable::parse($grid['year_from']);
        $from = $start->addMonthsNoOverflow($fromMonth - 1)->toDateString();
        $to = $start->addMonthsNoOverflow($toMonth - 1)->endOfMonth()->toDateString();
        $totals = $this->ledger->totals($budget->company_id, $from, $to);
        $rows = [];
        $income = ['budget' => 0, 'actual' => 0];
        $costs = ['budget' => 0, 'actual' => 0];
        foreach ($grid['rows'] as $r) {
            $b = array_sum(array_slice($r['amounts'], $fromMonth - 1, $toMonth - $fromMonth + 1));
            $t = $totals[$r['account_id']] ?? ['debit' => 0, 'credit' => 0];
            $a = $r['type'] === 'income' ? $t['credit'] - $t['debit'] : $t['debit'] - $t['credit'];
            if ($b === 0 && $a === 0) {
                continue;
            }
            $diff = $a - $b;
            $rows[] = ['account_id' => $r['account_id'], 'code' => $r['code'], 'name' => $r['name'], 'type' => $r['type'], 'budget_minor' => $b, 'actual_minor' => $a,
                'difference_minor' => $diff, 'better' => $r['type'] === 'income' ? $diff >= 0 : $diff <= 0];
            if ($r['type'] === 'income') {
                $income['budget'] += $b;
                $income['actual'] += $a;
            } else {
                $costs['budget'] += $b;
                $costs['actual'] += $a;
            }
        }

        return ['from' => $from, 'to' => $to, 'rows' => $rows, 'income' => $income, 'costs' => $costs,
            'profit' => ['budget' => $income['budget'] - $costs['budget'], 'actual' => $income['actual'] - $costs['actual']]];
    }

    /** @return list<Account> */
    private function plAccounts(string $companyId): array
    {
        return array_values(Account::query()->where('company_id', $companyId)->whereIn('type', ['income', 'expense'])->whereNull('archived_at')->orderBy('code')->get()->all());
    }

    /** @return array<string, mixed> */
    private function row(Budget $budget, string $accountId, int $month, int $amount): array
    {
        return ['id' => (string) Str::uuid7(), 'group_id' => $budget->group_id, 'company_id' => $budget->company_id, 'budget_id' => $budget->id,
            'account_id' => $accountId, 'month' => $month, 'amount_minor' => $amount];
    }
}
