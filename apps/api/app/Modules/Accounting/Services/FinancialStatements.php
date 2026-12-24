<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use Carbon\CarbonImmutable;

/**
 * Profit and loss, balance sheet and cash flow from the ledger (Sprint 35A,
 * ADR-0096). Amounts are shown the way people read them: income and profit
 * positive, costs positive in their section, liabilities and equity positive.
 *
 * - Profit and loss: income, cost of sales, gross profit, expenses, other
 *   income and costs, net profit; with the period before for comparison.
 * - Balance sheet: what you own, what you owe and equity at a date, with this
 *   year's profit and earlier years' retained earnings; it must balance.
 * - Cash flow (indirect): profit, changes in what customers and suppliers owe
 *   and other working capital, investing, financing; it must equal the change
 *   in the bank accounts.
 *
 * @phpstan-type Row array{account_id: string, code: string, name: string, amount_minor: int, compare_minor: int|null}
 * @phpstan-type Section array{key: string, label: string, rows: list<Row>, total_minor: int, compare_minor: int|null}
 */
final readonly class FinancialStatements
{
    public function __construct(private Ledger $ledger, private Books $books) {}

    /**
     * @return array{from: string, to: string, compare_from: string|null, compare_to: string|null, sections: list<Section>, gross_profit_minor: int, net_profit_minor: int, compare_gross_minor: int|null, compare_net_minor: int|null}
     */
    public function profitAndLoss(string $companyId, string $from, string $to, bool $compare = true): array
    {
        $accounts = $this->accounts($companyId);
        $now = $this->movements($companyId, $from, $to);
        $cf = $ct = null;
        $before = [];
        if ($compare) {
            $start = CarbonImmutable::parse($from);
            $end = CarbonImmutable::parse($to);
            $months = $start->day === 1 && $end->isLastOfMonth() ? (int) $start->diffInMonths($end->addDay()) : 0;
            if ($months >= 1 && $months <= 3) {
                // A month or a quarter compares with the one before it.
                $cf = $start->subMonthsNoOverflow($months)->toDateString();
                $ct = $start->subDay()->toDateString();
            } else {
                // Longer periods (a year so far, a year) compare with the same dates a year earlier.
                $cf = $start->subYearNoOverflow()->toDateString();
                $ct = $end->subYearNoOverflow()->toDateString();
            }
            $before = $this->movements($companyId, $cf, $ct);
        }
        $defs = [
            ['sales', 'Income', ['sales'], -1], ['cost_of_sales', 'Cost of sales', ['cost_of_sales'], 1],
            ['expense', 'Expenses', ['expense'], 1], ['other_income', 'Other income', ['other_income'], -1], ['other_expense', 'Other costs', ['other_expense'], 1],
        ];
        $sections = [];
        foreach ($defs as [$key, $label, $subtypes, $sign]) {
            $sections[] = $this->section($key, $label, array_filter($accounts, static fn (Account $a): bool => in_array($a->subtype, $subtypes, true) && in_array($a->type, ['income', 'expense'], true)),
                $now, $compare ? $before : null, $sign);
        }
        $t = static fn (string $k, bool $c = false): int => (int) (collect($sections)->firstWhere('key', $k)[$c ? 'compare_minor' : 'total_minor'] ?? 0);
        $gross = $t('sales') - $t('cost_of_sales');
        $net = $gross - $t('expense') + $t('other_income') - $t('other_expense');

        return ['from' => $from, 'to' => $to, 'compare_from' => $cf, 'compare_to' => $ct, 'sections' => $sections, 'gross_profit_minor' => $gross, 'net_profit_minor' => $net,
            'compare_gross_minor' => $compare ? $t('sales', true) - $t('cost_of_sales', true) : null,
            'compare_net_minor' => $compare ? $t('sales', true) - $t('cost_of_sales', true) - $t('expense', true) + $t('other_income', true) - $t('other_expense', true) : null];
    }

    /**
     * @return array{as_at: string, year_from: string, sections: list<Section>, assets_minor: int, liabilities_minor: int, equity_minor: int, balanced: bool, profit_this_year_minor: int}
     */
    public function balanceSheet(string $companyId, string $asAt): array
    {
        $book = $this->books->get($companyId);
        [$yearFrom] = Books::yearOf($book, CarbonImmutable::parse($asAt));
        $accounts = $this->accounts($companyId);
        $all = $this->movements($companyId, null, $asAt);
        $beforeYear = $this->movements($companyId, null, $yearFrom->subDay()->toDateString());
        $priorProfit = $thisYear = 0;
        foreach ($accounts as $a) {
            if (in_array($a->type, ['income', 'expense'], true)) {
                $priorProfit += -($beforeYear[$a->id] ?? 0);
                $thisYear += -(($all[$a->id] ?? 0) - ($beforeYear[$a->id] ?? 0));
            }
        }
        $current = ['bank', 'receivable', 'current_asset', 'vat', 'stock'];
        $sections = [
            $this->section('current_assets', 'What you own now (current assets)', array_filter($accounts, static fn (Account $a): bool => $a->type === 'asset' && in_array($a->subtype, $current, true)), $all, null, 1),
            $this->section('non_current_assets', 'What you own for longer (non-current assets)', array_filter($accounts, static fn (Account $a): bool => $a->type === 'asset' && ! in_array($a->subtype, $current, true)), $all, null, 1),
            $this->section('current_liabilities', 'What you owe now (current liabilities)', array_filter($accounts, static fn (Account $a): bool => $a->type === 'liability' && $a->subtype !== 'non_current_liability'), $all, null, -1),
            $this->section('non_current_liabilities', 'What you owe later (non-current liabilities)', array_filter($accounts, static fn (Account $a): bool => $a->type === 'liability' && $a->subtype === 'non_current_liability'), $all, null, -1),
        ];
        $equity = $this->section('equity', 'Equity', array_filter($accounts, static fn (Account $a): bool => $a->type === 'equity'), $all, null, -1);
        // Retained earnings: what's posted there plus every earlier year's profit; this year's profit on its own line.
        $rows = [];
        foreach ($equity['rows'] as $r) {
            $rows[] = $r;
        }
        $re = null;
        foreach ($accounts as $a) {
            if ($a->system_key === 'retained_earnings') {
                $re = $a;
            }
        }
        $rows = array_values(array_filter($rows, static fn (array $r): bool => $re === null || $r['account_id'] !== $re->id));
        $reAmount = -($all[$re->id ?? ''] ?? 0) + $priorProfit;
        if ($re !== null && $reAmount !== 0) {
            $rows[] = ['account_id' => $re->id, 'code' => $re->code, 'name' => $re->name.' (earlier years)', 'amount_minor' => $reAmount, 'compare_minor' => null];
        }
        if ($thisYear !== 0) {
            $rows[] = ['account_id' => '', 'code' => '', 'name' => 'Profit this year so far', 'amount_minor' => $thisYear, 'compare_minor' => null];
        }
        $equity['rows'] = $rows;
        $equity['total_minor'] = array_sum(array_column($rows, 'amount_minor'));
        $sections[] = $equity;
        $assets = $sections[0]['total_minor'] + $sections[1]['total_minor'];
        $liabilities = $sections[2]['total_minor'] + $sections[3]['total_minor'];

        return ['as_at' => $asAt, 'year_from' => $yearFrom->toDateString(), 'sections' => $sections, 'assets_minor' => $assets, 'liabilities_minor' => $liabilities,
            'equity_minor' => $equity['total_minor'], 'balanced' => $assets === $liabilities + $equity['total_minor'], 'profit_this_year_minor' => $thisYear];
    }

    /**
     * @return array{from: string, to: string, lines: list<array{key: string, label: string, amount_minor: int}>, operating_minor: int, investing_minor: int, financing_minor: int, net_change_minor: int, cash_start_minor: int, cash_end_minor: int, agrees: bool}
     */
    public function cashFlow(string $companyId, string $from, string $to): array
    {
        $accounts = $this->accounts($companyId);
        $move = $this->movements($companyId, $from, $to);
        $profit = $this->profitAndLoss($companyId, $from, $to, false)['net_profit_minor'];
        $sum = function (callable $pick) use ($accounts, $move): int {
            $s = 0;
            foreach ($accounts as $a) {
                if ($pick($a)) {
                    $s += $move[$a->id] ?? 0;
                }
            }

            return $s; // debit-positive change
        };
        $receivables = -$sum(static fn (Account $a): bool => $a->type === 'asset' && $a->subtype === 'receivable');
        $otherCurrent = -$sum(static fn (Account $a): bool => $a->type === 'asset' && in_array($a->subtype, ['current_asset', 'vat', 'stock'], true));
        $payables = -$sum(static fn (Account $a): bool => $a->type === 'liability' && $a->subtype === 'payable');
        $otherLiab = -$sum(static fn (Account $a): bool => $a->type === 'liability' && in_array($a->subtype, ['current_liability', 'vat', 'payroll'], true));
        $investing = -$sum(static fn (Account $a): bool => $a->type === 'asset' && in_array($a->subtype, ['fixed_asset', 'non_current_asset'], true));
        $loans = -$sum(static fn (Account $a): bool => $a->type === 'liability' && $a->subtype === 'non_current_liability');
        $equity = -$sum(static fn (Account $a): bool => $a->type === 'equity');
        $operating = $profit + $receivables + $otherCurrent + $payables + $otherLiab;
        $financing = $loans + $equity;
        $cashChange = $sum(static fn (Account $a): bool => $a->type === 'asset' && $a->subtype === 'bank');
        $start = 0;
        $before = $this->movements($companyId, null, CarbonImmutable::parse($from)->subDay()->toDateString());
        foreach ($accounts as $a) {
            if ($a->type === 'asset' && $a->subtype === 'bank') {
                $start += $before[$a->id] ?? 0;
            }
        }
        $lines = [
            ['key' => 'profit', 'label' => 'Profit for the period', 'amount_minor' => $profit],
            ['key' => 'receivables', 'label' => $receivables >= 0 ? 'Customers paid more than you invoiced' : 'Customers owe you more', 'amount_minor' => $receivables],
            ['key' => 'payables', 'label' => $payables >= 0 ? 'You owe suppliers more' : 'You paid suppliers more than they billed', 'amount_minor' => $payables],
            ['key' => 'other_current', 'label' => 'Other short-term items (VAT, prepayments, stock)', 'amount_minor' => $otherCurrent],
            ['key' => 'other_liabilities', 'label' => 'Other amounts owed (VAT, PAYE, accruals)', 'amount_minor' => $otherLiab],
            ['key' => 'investing', 'label' => 'Equipment, vehicles and other long-term assets', 'amount_minor' => $investing],
            ['key' => 'loans', 'label' => 'Loans received or repaid', 'amount_minor' => $loans],
            ['key' => 'equity', 'label' => 'Money put in or taken out by owners', 'amount_minor' => $equity],
        ];

        return ['from' => $from, 'to' => $to, 'lines' => $lines, 'operating_minor' => $operating, 'investing_minor' => $investing, 'financing_minor' => $financing,
            'net_change_minor' => $operating + $investing + $financing, 'cash_start_minor' => $start, 'cash_end_minor' => $start + $cashChange, 'agrees' => $operating + $investing + $financing === $cashChange];
    }

    /** @return array<string, Account> */
    private function accounts(string $companyId): array
    {
        return Account::query()->where('company_id', $companyId)->orderBy('code')->get()->keyBy('id')->all();
    }

    /** @return array<string, int> debit-positive movement per account */
    private function movements(string $companyId, ?string $from, string $to): array
    {
        return array_map(static fn (array $t): int => $t['debit'] - $t['credit'], $this->ledger->totals($companyId, $from, $to));
    }

    /**
     * @param  array<string, Account>  $accounts
     * @param  array<string, int>  $now
     * @param  array<string, int>|null  $before
     * @return Section
     */
    private function section(string $key, string $label, array $accounts, array $now, ?array $before, int $sign): array
    {
        $rows = [];
        foreach ($accounts as $a) {
            $amount = $sign * ($now[$a->id] ?? 0);
            $cmp = $before === null ? null : $sign * ($before[$a->id] ?? 0);
            if ($amount === 0 && ($cmp ?? 0) === 0) {
                continue;
            }
            $rows[] = ['account_id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'amount_minor' => $amount, 'compare_minor' => $cmp];
        }

        return ['key' => $key, 'label' => $label, 'rows' => $rows, 'total_minor' => array_sum(array_column($rows, 'amount_minor')),
            'compare_minor' => $before === null ? null : array_sum(array_map(static fn (array $r): int => (int) $r['compare_minor'], $rows))];
    }
}
