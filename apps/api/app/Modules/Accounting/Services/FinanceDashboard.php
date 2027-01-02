<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Line;
use App\Modules\Accounting\Models\PostingIssue;
use App\Modules\Accounting\Permissions;
use App\Support\Dates\SaDate;
use Carbon\CarbonImmutable;

/**
 * The finance dashboard (Sprint 39A, ADR-0109): where the money is, what's
 * owed both ways, what's due to SARS and when, and twelve months of income,
 * costs and payroll, all read from the books so the numbers always agree
 * with the reports.
 */
final readonly class FinanceDashboard
{
    public function __construct(private AccountingAccess $access, private Ledger $ledger, private Books $books, private Ageing $ageing) {}

    /** @return array<string, mixed> */
    public function show(string $companyId, ?string $asAt = null): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'Only people who see the books can see the finance dashboard.');
        $book = $this->books->get($companyId);
        $today = CarbonImmutable::parse($asAt ?? SaDate::todayString());
        $accounts = Account::query()->where('company_id', $companyId)->get()->keyBy('id');
        $bal = array_map(static fn (array $t): int => $t['debit'] - $t['credit'], $this->ledger->totals($companyId, null, $today->toDateString()));
        $sum = static function (callable $match) use ($bal, $accounts): int {
            $t = 0;
            foreach ($bal as $id => $v) {
                $a = $accounts[$id] ?? null;
                if ($a !== null && $match($a)) {
                    $t += $v;
                }
            }

            return $t;
        };
        $key = static fn (string ...$keys): callable => static fn (Account $a): bool => in_array($a->system_key, $keys, true);
        $banks = [];
        foreach ($accounts as $a) {
            if ($a->subtype === 'bank' && $a->archived_at === null) {
                $banks[] = ['name' => $a->name, 'balance_minor' => $bal[$a->id] ?? 0];
            }
        }
        $debtors = $this->ageing->report($companyId, 'debtors', $today->toDateString(), 'due');
        $creditors = $this->ageing->report($companyId, 'creditors', $today->toDateString(), 'due');
        $months = $this->months($companyId, $accounts->all(), $today);
        $last3 = array_slice($months, -4, 3); // the three full months before this one
        $avgCosts = $last3 === [] ? 0 : intdiv(array_sum(array_column($last3, 'costs_minor')), count($last3));
        $cash = array_sum(array_column($banks, 'balance_minor'));
        $nextMonth7 = $today->addMonthNoOverflow()->setDay(7);
        $vatDue = -$sum($key('vat_output', 'vat_input', 'vat_control'));
        [$yearFrom] = Books::yearOf($book, $today);

        return [
            'as_at' => $today->toDateString(),
            'cash' => ['total_minor' => $cash, 'accounts' => $banks, 'months_covered' => $avgCosts > 0 ? round($cash / $avgCosts, 1) : null],
            'owed_to_you' => ['total_minor' => $debtors['total_minor'], 'overdue_minor' => $debtors['total_minor'] - $debtors['buckets']['current'],
                'over_60_minor' => $debtors['buckets']['days_61_90'] + $debtors['buckets']['days_90_plus'], 'top' => array_slice(array_map(static fn (array $r): array => [
                    'name' => $r['name'], 'total_minor' => $r['total_minor'], 'oldest_days' => $r['oldest_days']], $debtors['rows']), 0, 5)],
            'you_owe' => ['total_minor' => $creditors['total_minor'], 'overdue_minor' => $creditors['total_minor'] - $creditors['buckets']['current']],
            'sars' => [
                'payroll_minor' => -$sum($key('payroll_taxes')), 'payroll_due' => self::workingDayBefore($nextMonth7)->toDateString(),
                'vat_minor' => $vatDue,
            ],
            'staff' => ['salaries_owed_minor' => -$sum($key('salaries_payable')), 'deductions_owed_minor' => -$sum($key('payroll_deductions'))],
            'months' => $months,
            'year' => ['from' => $yearFrom->toDateString(), 'profit_minor' => array_sum(array_map(static fn (array $m): int => $m['profit_minor'],
                array_filter($months, static fn (array $m): bool => $m['month'] >= $yearFrom->format('Y-m'))))],
            'issues' => PostingIssue::query()->where('company_id', $companyId)->whereNull('resolved_at')->count(),
        ];
    }

    /**
     * Income, costs, profit and payroll for each of the last twelve months (this one so far).
     *
     * @param  array<string, Account>  $accounts
     * @return list<array{month: string, label: string, income_minor: int, costs_minor: int, profit_minor: int, payroll_minor: int}>
     */
    private function months(string $companyId, array $accounts, CarbonImmutable $today): array
    {
        $from = $today->startOfMonth()->subMonthsNoOverflow(11);
        $rows = Line::query()->where('company_id', $companyId)->whereBetween('date', [$from->toDateString(), $today->toDateString()])
            ->groupByRaw("account_id, to_char(date, 'YYYY-MM')")->selectRaw("account_id, to_char(date, 'YYYY-MM') as m, sum(debit_minor - credit_minor) as v")->get();
        $out = [];
        for ($m = $from; $m->lte($today); $m = $m->addMonthNoOverflow()) {
            $out[$m->format('Y-m')] = ['month' => $m->format('Y-m'), 'label' => $m->format('M'), 'income_minor' => 0, 'costs_minor' => 0, 'profit_minor' => 0, 'payroll_minor' => 0];
        }
        foreach ($rows as $r) {
            $a = $accounts[(string) $r->getAttribute('account_id')] ?? null;
            $k = (string) $r->getAttribute('m');
            if ($a === null || ! isset($out[$k])) {
                continue;
            }
            $v = (int) $r->getAttribute('v');
            if ($a->type === 'income') {
                $out[$k]['income_minor'] -= $v;
            } elseif ($a->type === 'expense') {
                $out[$k]['costs_minor'] += $v;
                if ($a->system_key === 'salaries') {
                    $out[$k]['payroll_minor'] += $v;
                }
            }
        }
        foreach ($out as &$o) {
            $o['profit_minor'] = $o['income_minor'] - $o['costs_minor'];
        }

        return array_values($out);
    }

    private static function workingDayBefore(CarbonImmutable $d): CarbonImmutable
    {
        while ($d->isWeekend() || in_array($d->format('m-d'), ['01-01', '03-21', '04-27', '05-01', '06-16', '08-09', '09-24', '12-16', '12-25', '12-26'], true)) {
            $d = $d->subDay();
        }

        return $d;
    }
}
