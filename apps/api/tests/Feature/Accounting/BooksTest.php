<?php

declare(strict_types=1);

use App\Modules\Accounting\Charts\ChartTemplates;
use App\Modules\Accounting\Models\Account;
use App\Modules\Audit\Models\AuditEvent;
use Tests\Support\Workspace;

/*
 * Sprint 32A (ADR-0086): books per company, a chart for the industry,
 * the financial year in months, and closing months.
 */
beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    $this->staff = $this->ws->addMember('company_member', 'Ekasi iT Solutions');
});

function setUpBooks(string $company, string $industry = 'services'): void
{
    api('POST', 'accounting/books', ['company_id' => $company, 'industry' => $industry, 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
}

it('sets up a company’s books from its industry, with the accounts the platform needs', function (): void {
    actAs($this->ws, $this->finance);
    api('GET', 'accounting/books?company_id='.$this->ekasi)->assertOk()->assertJsonPath('data.books', null)
        ->assertJsonPath('data.can_manage', true)->assertJsonPath('data.can_reopen', false)->assertJsonFragment(['key' => 'construction']);
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'mining', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertUnprocessable();
    setUpBooks($this->ekasi, 'construction');
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertConflict();

    $accounts = api('GET', 'accounting/accounts?company_id='.$this->ekasi)->assertOk()->json('data');
    $keys = array_filter(array_column($accounts, 'system_key'));
    foreach (ChartTemplates::systemKeys() as $key) {
        expect($keys)->toContain($key);
    }
    expect(array_column($accounts, 'name'))->toContain('Contract income')->toContain('Retentions owed to us');
    expect(collect($accounts)->firstWhere('system_key', 'intercompany_receivable')['intercompany'])->toBeTrue();
    expect($this->ws->within(fn () => AuditEvent::query()->where('action', 'accounting.books.set_up')->exists()))->toBeTrue();
});

it('shows the financial year in months from the year-end month', function (): void {
    $this->travelTo('2026-12-24');
    actAs($this->ws, $this->finance);
    setUpBooks($this->ekasi);
    $years = api('GET', 'accounting/books?company_id='.$this->ekasi)->json('data.years');
    expect($years[1]['label'])->toBe('Year ending 28 Feb 2027')->and($years[1]['months'])->toHaveCount(12)
        ->and($years[1]['months'][0]['label'])->toBe('Mar 2026')->and($years[0]['to'])->toBe('2026-02-28');
});

it('closes months, refuses unfinished ones, and only owners reopen with a reason', function (): void {
    $this->travelTo('2026-12-24');
    actAs($this->ws, $this->finance);
    setUpBooks($this->ekasi);
    api('POST', 'accounting/books/close', ['company_id' => $this->ekasi, 'through' => '2026-12-10'])->assertUnprocessable();
    $r = api('POST', 'accounting/books/close', ['company_id' => $this->ekasi, 'through' => '2026-11-15'])->assertOk()->assertJsonPath('data.books.lock_date', '2026-11-30');
    expect(collect($r->json('data.years.1.months'))->where('closed', true)->count())->toBe(9);
    api('POST', 'accounting/books/close', ['company_id' => $this->ekasi, 'through' => '2026-10-31'])->assertConflict();
    api('POST', 'accounting/books/reopen', ['company_id' => $this->ekasi, 'through' => '2026-09-30', 'reason' => 'Missed a supplier invoice.'])->assertForbidden();

    actAs($this->ws, $this->ws->owner);
    api('POST', 'accounting/books/reopen', ['company_id' => $this->ekasi, 'through' => '2026-09-30', 'reason' => 'no'])->assertUnprocessable();
    api('POST', 'accounting/books/reopen', ['company_id' => $this->ekasi, 'through' => '2026-09-30', 'reason' => 'Missed a supplier invoice for October.'])
        ->assertOk()->assertJsonPath('data.books.lock_date', '2026-09-30');
    $event = $this->ws->within(fn () => AuditEvent::query()->where('action', 'accounting.period.reopened')->first());
    expect($event?->changes['after']['reason'] ?? null)->toBe('Missed a supplier invoice for October.');
});

it('lets the books be shaped: add, rename, renumber, archive, but system accounts keep their type', function (): void {
    actAs($this->ws, $this->finance);
    setUpBooks($this->ekasi);
    $id = api('POST', 'accounting/accounts', ['company_id' => $this->ekasi, 'code' => '6460', 'name' => 'Generator diesel', 'type' => 'expense', 'subtype' => 'expense'])
        ->assertCreated()->json('data.id');
    api('POST', 'accounting/accounts', ['company_id' => $this->ekasi, 'code' => '6460', 'name' => 'Again', 'type' => 'expense', 'subtype' => 'expense'])->assertUnprocessable()
        ->assertJsonPath('title', 'That number is taken');
    api('POST', 'accounting/accounts', ['company_id' => $this->ekasi, 'code' => '6470', 'name' => 'Odd', 'type' => 'expense', 'subtype' => 'bank'])->assertUnprocessable();
    api('PUT', "accounting/accounts/{$id}", ['name' => 'Generator fuel'])->assertOk()->assertJsonPath('data.name', 'Generator fuel');
    api('POST', "accounting/accounts/{$id}/archive")->assertOk()->assertJsonPath('data.archived', true);
    expect(array_column(api('GET', 'accounting/accounts?company_id='.$this->ekasi)->json('data'), 'id'))->not->toContain($id);
    api('POST', "accounting/accounts/{$id}/restore")->assertOk();

    $debtors = $this->ws->within(fn () => Account::query()->where('company_id', $this->ekasi)->where('system_key', 'debtors')->value('id'));
    api('PUT', "accounting/accounts/{$debtors}", ['name' => 'Trade debtors', 'code' => '1110'])->assertOk();
    api('PUT', "accounting/accounts/{$debtors}", ['type' => 'liability', 'subtype' => 'payable'])->assertConflict();
    api('POST', "accounting/accounts/{$debtors}/archive")->assertConflict();
});

it('keeps the books to the people allowed and to each company', function (): void {
    actAs($this->ws, $this->finance);
    setUpBooks($this->ekasi);
    api('GET', 'accounting/books?company_id='.$this->julocode)->assertForbidden(); // finance only in Ekasi
    api('POST', 'accounting/books', ['company_id' => $this->julocode, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertForbidden();

    actAs($this->ws, $this->staff);
    api('GET', 'accounting/books?company_id='.$this->ekasi)->assertForbidden();
    api('GET', 'accounting/accounts?company_id='.$this->ekasi)->assertForbidden();

    $id = $this->ws->within(fn () => Account::query()->where('company_id', $this->ekasi)->value('id'));
    $other = Workspace::create('Other Group');
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('PUT', "accounting/accounts/{$id}", ['name' => 'Hacked'])->assertNotFound();
    api('POST', "accounting/accounts/{$id}/archive")->assertNotFound();
    expect($other->within(fn () => Account::query()->count()))->toBe(0);
});
