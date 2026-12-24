<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Workspace;

/*
 * Sprint 35A (ADR-0096): profit and loss, balance sheet and cash flow from the ledger.
 */
beforeEach(function (): void {
    $this->travelTo('2026-12-24 10:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2025-03-01'])->assertCreated();
    actAs($this->ws, $this->finance);
    $this->acc = fn (string $code): string => (string) $this->ws->within(fn () => DB::table('acc_accounts')->where('company_id', $this->ekasi)->where('code', $code)->value('id'));
    $this->j = function (string $date, string $memo, array $lines): void {
        api('POST', 'accounting/journals', ['company_id' => $this->ekasi, 'date' => $date, 'memo' => $memo,
            'lines' => array_map(fn ($l) => ['account_id' => ($this->acc)($l[0]), ...($l[1] > 0 ? ['debit_minor' => $l[1]] : ['credit_minor' => -$l[1]])], $lines)])->assertCreated();
    };
    // Opening: R 50 000 in the bank from the owners.
    api('PUT', 'accounting/opening-balances', ['company_id' => $this->ekasi, 'balances' => [['account_id' => ($this->acc)('1000'), 'amount_minor' => 5000000], ['account_id' => ($this->acc)('3000'), 'amount_minor' => -5000000]]])->assertOk();
    // Last year: R 20 000 sales on account (paid), R 8 000 costs paid.
    ($this->j)('2025-06-10', 'Sales', [['1100', 2000000], ['4000', -2000000]]);
    ($this->j)('2025-07-01', 'Paid', [['1000', 2000000], ['1100', -2000000]]);
    ($this->j)('2025-08-01', 'Rent', [['6500', 800000], ['1000', -800000]]);
    // This year (from 1 Mar 2026): R 30 000 sales, R 10 000 still owed by customers; R 12 000 costs, R 2 000 still owed to suppliers; a R 15 000 laptop; a R 25 000 loan.
    ($this->j)('2026-04-10', 'Sales', [['1100', 3000000], ['4000', -3000000]]);
    ($this->j)('2026-05-10', 'Customers paid', [['1000', 2000000], ['1100', -2000000]]);
    ($this->j)('2026-06-01', 'Cost of sales', [['5000', 1200000], ['2000', -1200000]]);
    ($this->j)('2026-06-20', 'Paid suppliers', [['2000', 1000000], ['1000', -1000000]]);
    ($this->j)('2026-07-01', 'Laptop', [['1520', 1500000], ['1000', -1500000]]);
    ($this->j)('2026-08-01', 'Loan', [['1000', 2500000], ['2600', -2500000]]);
});

it('shows profit and loss for a period with the period before', function (): void {
    $r = api('GET', 'accounting/reports/profit-and-loss?company_id='.$this->ekasi.'&from=2026-03-01&to=2026-08-31')->assertOk()->json('data');
    expect($r['gross_profit_minor'])->toBe(1800000)->and($r['net_profit_minor'])->toBe(1800000)
        ->and(collect($r['sections'])->firstWhere('key', 'sales')['total_minor'])->toBe(3000000)
        ->and($r['compare_from'])->toBe('2025-03-01')->and($r['compare_to'])->toBe('2025-08-31')->and($r['compare_net_minor'])->toBe(1200000);
    $june = api('GET', 'accounting/reports/profit-and-loss?company_id='.$this->ekasi.'&from=2026-06-01&to=2026-06-30')->json('data');
    expect([$june['compare_from'], $june['compare_to']])->toBe(['2026-05-01', '2026-05-31']);
    $last = api('GET', 'accounting/reports/profit-and-loss?company_id='.$this->ekasi.'&from=2025-03-01&to=2026-02-28')->json('data');
    expect($last['net_profit_minor'])->toBe(1200000)->and(collect($last['sections'])->firstWhere('key', 'expense')['rows'][0])->toMatchArray(['code' => '6500', 'amount_minor' => 800000]);
});

it('shows a balance sheet that balances, with earlier years’ profit and this year’s', function (): void {
    $b = api('GET', 'accounting/reports/balance-sheet?company_id='.$this->ekasi.'&to=2026-08-31')->assertOk()->json('data');
    // Bank: 50 000 + 20 000 − 8 000 + 20 000 − 10 000 − 15 000 + 25 000 = 82 000; debtors 10 000; laptop 15 000.
    expect($b['assets_minor'])->toBe(8200000 + 1000000 + 1500000)
        ->and($b['liabilities_minor'])->toBe(200000 + 2500000)
        ->and($b['equity_minor'])->toBe(5000000 + 1200000 + 1800000)
        ->and($b['balanced'])->toBeTrue()->and($b['profit_this_year_minor'])->toBe(1800000);
    $names = array_column(collect($b['sections'])->firstWhere('key', 'equity')['rows'], 'name');
    expect($names)->toContain('Retained earnings (earlier years)')->toContain('Profit this year so far');
});

it('shows a cash flow that agrees with the change in the bank', function (): void {
    $c = api('GET', 'accounting/reports/cash-flow?company_id='.$this->ekasi.'&from=2026-03-01&to=2026-08-31')->assertOk()->json('data');
    $lines = collect($c['lines'])->pluck('amount_minor', 'key')->all();
    expect($lines)->toMatchArray(['profit' => 1800000, 'receivables' => -1000000, 'payables' => 200000, 'investing' => -1500000, 'loans' => 2500000])
        ->and($c['operating_minor'])->toBe(1000000)->and($c['net_change_minor'])->toBe(2000000)
        ->and($c['cash_start_minor'])->toBe(6200000)->and($c['cash_end_minor'])->toBe(8200000)->and($c['agrees'])->toBeTrue();
    $csv = $this->get($this->ws->url('accounting/reports/cash-flow?company_id='.$this->ekasi.'&from=2026-03-01&to=2026-08-31&format=csv'), ['Origin' => $this->origin])->assertOk()->getContent();
    expect($csv)->toContain('"Net change in cash",20000.00');
});

it('keeps reports to people who can see the books', function (): void {
    actAs($this->ws, $this->ws->addMember('company_member', 'Ekasi iT Solutions'));
    api('GET', 'accounting/reports/balance-sheet?company_id='.$this->ekasi)->assertForbidden();
    $other = Workspace::create('Other Group', ['Other Co']);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', 'accounting/reports/profit-and-loss?company_id='.$this->ekasi)->assertForbidden();
});
