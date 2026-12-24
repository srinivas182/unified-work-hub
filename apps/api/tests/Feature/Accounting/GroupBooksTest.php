<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\Account;
use Tests\Support\Workspace;

/* Sprint 32D (ADR-0089): the group's books side by side, with loans between companies checked. */
beforeEach(function (): void {
    $this->travelTo('2026-12-24');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode', 'Gatsheni Property']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    actAs($this->ws, $this->ws->owner);
    foreach ([$this->ekasi, $this->julo] as $c) {
        api('POST', 'accounting/books', ['company_id' => $c, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    }
    $this->acc = fn (string $company, string $code): string => (string) $this->ws->within(fn () => Account::query()->where('company_id', $company)->where('code', $code)->value('id'));
});

it('shows each company’s position and checks the loans between companies agree', function (): void {
    $j = fn (string $c, array $lines) => api('POST', 'accounting/journals', ['company_id' => $c, 'date' => '2026-06-01', 'memo' => 'Loan', 'lines' => $lines])->assertCreated();
    // Ekasi lent Julocode R50 000; Julocode only recorded R40 000.
    $j($this->ekasi, [['account_id' => ($this->acc)($this->ekasi, '1600'), 'debit_minor' => 5_000_000], ['account_id' => ($this->acc)($this->ekasi, '1000'), 'credit_minor' => 5_000_000]]);
    $j($this->julo, [['account_id' => ($this->acc)($this->julo, '1000'), 'debit_minor' => 4_000_000], ['account_id' => ($this->acc)($this->julo, '2600'), 'credit_minor' => 4_000_000]]);
    $j($this->julo, [['account_id' => ($this->acc)($this->julo, '1000'), 'debit_minor' => 1_000_000], ['account_id' => ($this->acc)($this->julo, '4000'), 'credit_minor' => 1_000_000]]);

    $g = api('GET', 'accounting/group')->assertOk()->json('data');
    $by = collect($g['companies'])->keyBy('name');
    expect($by['Gatsheni Property']['books'])->toBeFalse()
        ->and($by['Ekasi iT Solutions']['owed_by_group_minor'])->toBe(5_000_000)
        ->and($by['Julocode']['owes_group_minor'])->toBe(4_000_000)
        ->and($by['Julocode']['profit_minor'])->toBe(1_000_000)
        ->and($by['Julocode']['assets_minor'])->toBe(5_000_000)
        ->and($by['Julocode']['balanced'])->toBeTrue()
        ->and($g['between'])->toBe(['owed_to' => 5_000_000, 'owed_by' => 4_000_000, 'difference' => 1_000_000]);
});

it('shows only the companies a person may see', function (): void {
    actAs($this->ws, $this->ws->addMember('finance', 'Julocode'));
    $names = array_column(api('GET', 'accounting/group')->assertOk()->json('data.companies'), 'name');
    expect($names)->toBe(['Julocode']);
    actAs($this->ws, $this->ws->addMember('company_member', 'Julocode'));
    expect(api('GET', 'accounting/group')->assertOk()->json('data.companies'))->toBe([]);
});
