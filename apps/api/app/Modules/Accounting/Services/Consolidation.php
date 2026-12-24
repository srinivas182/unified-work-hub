<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Book;
use App\Modules\Accounting\Permissions;
use App\Modules\Organisation\Contracts\Organisations;

/**
 * The group's consolidated statements (Sprint 35C, ADR-0098).
 *
 * Each company's profit and loss and balance sheet (35A) are laid side by side
 * and added up, line by line (accounts with the same code and name are one
 * line). Amounts on accounts marked "between group companies" are removed:
 * loans to and from group companies, and any income or cost accounts the
 * group marks the same way (management fees, rent between companies). When
 * the two sides don't agree, the difference is shown on its own line so the
 * group statements still add up and the gap is plain to see.
 *
 * @phpstan-type ConsRow array{key: string, code: string, name: string, amounts: array<string, int>, eliminated_minor: int, group_minor: int, between: bool}
 * @phpstan-type ConsSection array{key: string, label: string, rows: list<ConsRow>, totals: array<string, int>, eliminated_minor: int, group_minor: int}
 */
final readonly class Consolidation
{
    public function __construct(private FinancialStatements $statements, private AccountingAccess $access, private Organisations $organisations) {}

    /**
     * @return array{from: string, to: string, companies: list<array{company_id: string, name: string}>, missing: list<string>, sections: list<ConsSection>, profit: array<string, int>, profit_eliminated_minor: int, group_profit_minor: int, difference_minor: int}
     */
    public function profitAndLoss(string $from, string $to): array
    {
        [$companies, $missing, $between] = $this->companies();
        $per = [];
        foreach ($companies as $c) {
            $per[$c['company_id']] = $this->statements->profitAndLoss($c['company_id'], $from, $to, false);
        }
        $sections = $this->merge($per, $between);
        $profit = [];
        foreach ($per as $id => $r) {
            $profit[$id] = $r['net_profit_minor'];
        }
        $sign = ['sales' => 1, 'other_income' => 1, 'cost_of_sales' => -1, 'expense' => -1, 'other_expense' => -1];
        $eliminated = 0;
        foreach ($sections as $s) {
            $eliminated += ($sign[$s['key']] ?? 0) * $s['eliminated_minor'];
        }

        return ['from' => $from, 'to' => $to, 'companies' => $companies, 'missing' => $missing, 'sections' => $sections, 'profit' => $profit,
            'profit_eliminated_minor' => $eliminated, 'group_profit_minor' => array_sum($profit) + $eliminated,
            // Income between companies should equal costs between companies; what's left changes group profit.
            'difference_minor' => $eliminated];
    }

    /**
     * @return array{as_at: string, companies: list<array{company_id: string, name: string}>, missing: list<string>, sections: list<ConsSection>, assets_minor: int, liabilities_minor: int, equity_minor: int, balanced: bool, difference_minor: int}
     */
    public function balanceSheet(string $asAt): array
    {
        [$companies, $missing, $between] = $this->companies();
        $per = [];
        foreach ($companies as $c) {
            $per[$c['company_id']] = $this->statements->balanceSheet($c['company_id'], $asAt);
        }
        $sections = $this->merge($per, $between);
        $total = static fn (array $keys): int => array_sum(array_map(static fn (array $s): int => in_array($s['key'], $keys, true) ? $s['group_minor'] : 0, $sections));
        $assets = $total(['current_assets', 'non_current_assets']);
        $liabilities = $total(['current_liabilities', 'non_current_liabilities']);
        $equity = $total(['equity']);
        // Loans to group companies that don't match loans from them leave a gap; show it in equity so the group still balances.
        $difference = $assets - $liabilities - $equity;
        if ($difference !== 0) {
            foreach ($sections as &$s) {
                if ($s['key'] === 'equity') {
                    $s['rows'][] = ['key' => 'between-difference', 'code' => '', 'name' => 'Loans between group companies that don’t agree', 'amounts' => [], 'eliminated_minor' => $difference,
                        'group_minor' => $difference, 'between' => true];
                    $s['eliminated_minor'] += $difference;
                    $s['group_minor'] += $difference;
                }
            }
            unset($s);
            $equity += $difference;
        }

        return ['as_at' => $asAt, 'companies' => $companies, 'missing' => $missing, 'sections' => $sections, 'assets_minor' => $assets, 'liabilities_minor' => $liabilities,
            'equity_minor' => $equity, 'balanced' => $assets === $liabilities + $equity, 'difference_minor' => $difference];
    }

    /**
     * Companies in the group the person can see, with books; those without books; and the accounts marked between companies.
     *
     * @return array{0: list<array{company_id: string, name: string}>, 1: list<string>, 2: array<string, true>}
     */
    private function companies(): array
    {
        $names = $this->organisations->companyNames();
        $allowed = $this->access->companies(Permissions::VIEW);
        $withBooks = Book::query()->whereIn('company_id', $allowed)->pluck('company_id')->map(fn ($id): string => (string) $id)->all();
        $companies = [];
        $missing = [];
        foreach ($allowed as $id) {
            if (in_array($id, $withBooks, true)) {
                $companies[] = ['company_id' => $id, 'name' => $names[$id] ?? ''];
            } else {
                $missing[] = $names[$id] ?? '';
            }
        }
        usort($companies, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
        $between = [];
        foreach (Account::query()->whereIn('company_id', $withBooks)->where('intercompany', true)->pluck('id') as $id) {
            $between[(string) $id] = true;
        }

        return [$companies, $missing, $between];
    }

    /**
     * @param  array<string, array{sections: list<array{key: string, label: string, rows: list<array{account_id: string, code: string, name: string, amount_minor: int, compare_minor: int|null}>, total_minor: int, compare_minor: int|null}>}>  $per
     * @param  array<string, true>  $between
     * @return list<ConsSection>
     */
    private function merge(array $per, array $between): array
    {
        /** @var array<string, string> $labels */
        $labels = [];
        /** @var array<string, array<string, array{code: string, name: string, between: bool}>> $meta */
        $meta = [];
        /** @var array<string, array<string, array<string, int>>> $amounts */
        $amounts = [];
        /** @var array<string, array<string, int>> $totals */
        $totals = [];
        foreach ($per as $companyId => $statement) {
            foreach ($statement['sections'] as $section) {
                $sk = $section['key'];
                $labels[$sk] ??= $section['label'];
                foreach ($section['rows'] as $row) {
                    $key = $row['code'].'|'.mb_strtolower($row['name']);
                    $isBetween = isset($between[$row['account_id']]);
                    $meta[$sk][$key] = ['code' => $row['code'], 'name' => $row['name'], 'between' => ($meta[$sk][$key]['between'] ?? false) || $isBetween];
                    $amounts[$sk][$key][$companyId] = ($amounts[$sk][$key][$companyId] ?? 0) + $row['amount_minor'];
                }
                $totals[$sk][$companyId] = ($totals[$sk][$companyId] ?? 0) + $section['total_minor'];
            }
        }
        $sections = [];
        foreach ($labels as $sk => $label) {
            $rows = [];
            $eliminated = 0;
            $group = 0;
            foreach ($meta[$sk] ?? [] as $key => $m) {
                $by = $amounts[$sk][$key] ?? [];
                $sum = array_sum($by);
                $out = $m['between'] ? -$sum : 0;
                $rows[] = ['key' => $key, 'code' => $m['code'], 'name' => $m['name'], 'amounts' => $by, 'eliminated_minor' => $out, 'group_minor' => $sum + $out, 'between' => $m['between']];
                $eliminated += $out;
                $group += $sum + $out;
            }
            usort($rows, static fn (array $a, array $b): int => strcmp($a['code'], $b['code']));
            $sections[] = ['key' => $sk, 'label' => $label, 'rows' => $rows, 'totals' => $totals[$sk] ?? [], 'eliminated_minor' => $eliminated, 'group_minor' => $group];
        }

        return $sections;
    }
}
