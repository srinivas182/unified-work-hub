<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Workspace;

/*
 * Sprint 35B (ADR-0097): budgets against actuals.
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
    $this->j = fn (string $date, string $dr, string $cr, int $amount) => api('POST', 'accounting/journals', ['company_id' => $this->ekasi, 'date' => $date, 'memo' => 'Entry',
        'lines' => [['account_id' => ($this->acc)($dr), 'debit_minor' => $amount], ['account_id' => ($this->acc)($cr), 'credit_minor' => $amount]]])->assertCreated();
    // Last year: R 10 000 sales in April 2025 and R 4 000 rent in May 2025.
    ($this->j)('2025-04-15', '1100', '4000', 1000000);
    ($this->j)('2025-05-01', '6500', '1000', 400000);
});

it('starts a budget from last year’s actuals plus a percentage, month by month', function (): void {
    $b = api('POST', 'accounting/budgets', ['company_id' => $this->ekasi, 'start' => 'last_year', 'percent' => 10])->assertCreated()->json('data');
    expect($b['year_from'])->toBe('2026-03-01')->and($b['name'])->toBe('Budget for the year ending 28 February 2027')->and($b['months'][0])->toBe('Mar 2026');
    $sales = collect($b['rows'])->firstWhere('code', '4000');
    $rent = collect($b['rows'])->firstWhere('code', '6500');
    expect($sales['amounts'][1])->toBe(1100000)->and($sales['total_minor'])->toBe(1100000)->and($rent['amounts'][2])->toBe(440000);
    api('POST', 'accounting/budgets', ['company_id' => $this->ekasi, 'start' => 'empty'])->assertConflict();
    expect(api('GET', 'accounting/budgets?company_id='.$this->ekasi)->json('data'))->toHaveCount(1);
});

it('spreads a year evenly or takes twelve months, and compares with actuals', function (): void {
    $b = api('POST', 'accounting/budgets', ['company_id' => $this->ekasi, 'start' => 'empty'])->assertCreated()->json('data');
    api('PUT', "accounting/budgets/{$b['id']}/rows", ['account_id' => ($this->acc)('4000'), 'year_total' => 12000005])->assertOk();
    $g = api('PUT', "accounting/budgets/{$b['id']}/rows", ['account_id' => ($this->acc)('6500'), 'amounts' => array_fill(0, 12, 400000)])->assertOk()->json('data');
    $sales = collect($g['rows'])->firstWhere('code', '4000');
    expect($sales['amounts'][0])->toBe(1000000)->and($sales['amounts'][11])->toBe(1000005)->and($sales['total_minor'])->toBe(12000005);
    api('PUT', "accounting/budgets/{$b['id']}/rows", ['account_id' => ($this->acc)('1000'), 'year_total' => 100])->assertUnprocessable();

    // Actual March–May 2026: sales R 25 000, rent R 15 000.
    ($this->j)('2026-03-10', '1100', '4000', 2500000);
    ($this->j)('2026-04-01', '6500', '1000', 1500000);
    $c = api('GET', "accounting/budgets/{$b['id']}/compare?from_month=1&to_month=3")->assertOk()->json('data');
    expect([$c['from'], $c['to']])->toBe(['2026-03-01', '2026-05-31'])
        ->and(collect($c['rows'])->firstWhere('code', '4000'))->toMatchArray(['budget_minor' => 3000000, 'actual_minor' => 2500000, 'difference_minor' => -500000, 'better' => false])
        ->and(collect($c['rows'])->firstWhere('code', '6500'))->toMatchArray(['budget_minor' => 1200000, 'actual_minor' => 1500000, 'better' => false])
        ->and($c['profit'])->toBe(['budget' => 1800000, 'actual' => 1000000]);
});

it('keeps budgets to people who manage the books', function (): void {
    $b = api('POST', 'accounting/budgets', ['company_id' => $this->ekasi, 'start' => 'empty'])->json('data');
    actAs($this->ws, $this->ws->addMember('company_member', 'Ekasi iT Solutions'));
    api('GET', 'accounting/budgets?company_id='.$this->ekasi)->assertForbidden();
    api('PUT', "accounting/budgets/{$b['id']}/rows", ['account_id' => ($this->acc)('4000'), 'year_total' => 1])->assertForbidden();
    $other = Workspace::create('Other Group', ['Other Co']);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "accounting/budgets/{$b['id']}")->assertNotFound();
    expect($other->within(fn () => DB::table('acc_budget_lines')->count() + DB::table('acc_budgets')->count()))->toBe(0);
});
