<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Workspace;

/*
 * Sprint 35C (ADR-0098): consolidated statements with amounts between group companies removed.
 */
beforeEach(function (): void {
    $this->travelTo('2026-12-24 10:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    actAs($this->ws, $this->ws->owner);
    foreach ([$this->ekasi, $this->julocode] as $c) {
        api('POST', 'accounting/books', ['company_id' => $c, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    }
    $this->acc = fn (string $company, string $code): string => (string) $this->ws->within(fn () => DB::table('acc_accounts')->where('company_id', $company)->where('code', $code)->value('id'));
    $this->j = fn (string $company, string $date, string $dr, string $cr, int $amount) => api('POST', 'accounting/journals', ['company_id' => $company, 'date' => $date, 'memo' => 'Entry',
        'lines' => [['account_id' => ($this->acc)($company, $dr), 'debit_minor' => $amount], ['account_id' => ($this->acc)($company, $cr), 'credit_minor' => $amount]]])->assertCreated();

    // Ekasi: R 100 000 sales to outside clients; lends Julocode R 50 000.
    ($this->j)($this->ekasi, '2026-04-01', '1000', '4000', 10000000);
    ($this->j)($this->ekasi, '2026-04-10', '1600', '1000', 5000000);
    // Julocode: R 30 000 sales; owes Ekasi R 50 000; R 20 000 costs.
    ($this->j)($this->julocode, '2026-04-02', '1000', '4000', 3000000);
    ($this->j)($this->julocode, '2026-04-10', '1000', '2600', 5000000);
    ($this->j)($this->julocode, '2026-05-01', '6500', '1000', 2000000);
    // A management fee Ekasi charges Julocode, on accounts marked between group companies: R 5 000.
    $fee = api('POST', 'accounting/accounts', ['company_id' => $this->ekasi, 'code' => '4500', 'name' => 'Management fees from group companies', 'type' => 'income', 'subtype' => 'other_income', 'intercompany' => true])->assertCreated()->json('data.id');
    $cost = api('POST', 'accounting/accounts', ['company_id' => $this->julocode, 'code' => '6950', 'name' => 'Management fees to group companies', 'type' => 'expense', 'subtype' => 'other_expense', 'intercompany' => true])->assertCreated()->json('data.id');
    ($this->j)($this->ekasi, '2026-06-01', '1100', '4500', 500000);
    ($this->j)($this->julocode, '2026-06-01', '6950', '2000', 500000);
});

it('adds the companies’ profit up and removes the management fee between them', function (): void {
    $r = api('GET', 'accounting/group/profit-and-loss?from=2026-03-01&to=2026-12-24')->assertOk()->json('data');
    expect(array_column($r['companies'], 'name'))->toBe(['Ekasi iT Solutions', 'Julocode'])
        ->and($r['profit'])->toBe([$this->ekasi => 10500000, $this->julocode => 500000])
        ->and($r['group_profit_minor'])->toBe(10500000 + 500000)->and($r['difference_minor'])->toBe(0);
    $fees = collect(collect($r['sections'])->firstWhere('key', 'other_income')['rows'])->firstWhere('code', '4500');
    expect($fees)->toMatchArray(['between' => true, 'eliminated_minor' => -500000, 'group_minor' => 0]);
    $sales = collect(collect($r['sections'])->firstWhere('key', 'sales')['rows'])->firstWhere('code', '4000');
    expect($sales['amounts'])->toBe([$this->ekasi => 10000000, $this->julocode => 3000000])->and($sales['group_minor'])->toBe(13000000);
});

it('removes the loan between companies from the group balance sheet, and shows a gap when the sides don’t agree', function (): void {
    $b = api('GET', 'accounting/group/balance-sheet?as_at=2026-12-24')->assertOk()->json('data');
    expect($b['balanced'])->toBeTrue()->and($b['difference_minor'])->toBe(0);
    $loan = collect(collect($b['sections'])->firstWhere('key', 'non_current_assets')['rows'])->firstWhere('code', '1600');
    expect($loan)->toMatchArray(['between' => true, 'group_minor' => 0]);
    // Bank: Ekasi 100 000 − 50 000; Julocode 30 000 + 50 000 − 20 000 = 110 000; debtors 5 000 (the fee, still owed inside the group but on ordinary accounts).
    expect($b['assets_minor'])->toBe(11000000 + 500000);

    // Julocode repays R 10 000 that Ekasi hasn't recorded: the group shows the R 10 000 gap.
    ($this->j)($this->julocode, '2026-07-01', '2600', '1000', 1000000);
    $b = api('GET', 'accounting/group/balance-sheet?as_at=2026-12-24')->json('data');
    expect($b['difference_minor'])->toBe(-1000000)->and($b['balanced'])->toBeTrue();
    expect(collect(collect($b['sections'])->firstWhere('key', 'equity')['rows'])->firstWhere('key', 'between-difference')['group_minor'])->toBe(-1000000);
});

it('includes only the companies the person can see, and says which have no books', function (): void {
    $jul = $this->ws->addMember('finance', 'Julocode');
    actAs($this->ws, $jul);
    $r = api('GET', 'accounting/group/profit-and-loss?from=2026-03-01&to=2026-12-24')->json('data');
    expect(array_column($r['companies'], 'company_id'))->toBe([$this->julocode]);
    $other = Workspace::create('Other Group', ['Other Co']);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    $o = api('GET', 'accounting/group/balance-sheet')->assertOk()->json('data');
    expect($o['companies'])->toBe([])->and($o['missing'])->toContain('Other Co');
});
