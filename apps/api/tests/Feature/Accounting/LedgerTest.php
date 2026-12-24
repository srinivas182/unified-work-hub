<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\Line;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 32B (ADR-0087): the general ledger. Balanced, only ever added to,
 * closed months respected, by the service and by the database itself.
 */
beforeEach(function (): void {
    $this->travelTo('2026-12-24');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    actAs($this->ws, $this->finance);
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2025-03-01'])->assertCreated();
    $this->acc = fn (string $code): string => (string) $this->ws->within(fn () => Account::query()->where('company_id', $this->ekasi)->where('code', $code)->value('id'));
});

function journal(string $company, string $date, array $lines, string $memo = 'Test journal'): TestResponse
{
    return api('POST', 'accounting/journals', ['company_id' => $company, 'date' => $date, 'memo' => $memo, 'lines' => $lines]);
}

it('posts balanced journals with numbers in order and refuses ones that don’t balance', function (): void {
    $bank = ($this->acc)('1000');
    $capital = ($this->acc)('3000');
    $first = journal($this->ekasi, '2026-03-01', [['account_id' => $bank, 'debit_minor' => 1_000_000], ['account_id' => $capital, 'credit_minor' => 1_000_000]], 'Owner put money in')
        ->assertCreated()->assertJsonPath('data.number', 'J-000001')->assertJsonPath('data.posted_by', $this->finance->name);
    journal($this->ekasi, '2026-03-02', [['account_id' => $bank, 'debit_minor' => 500], ['account_id' => $capital, 'credit_minor' => 500]])->assertJsonPath('data.number', 'J-000002');
    journal($this->ekasi, '2026-03-02', [['account_id' => $bank, 'debit_minor' => 500], ['account_id' => $capital, 'credit_minor' => 400]])
        ->assertUnprocessable()->assertJsonPath('title', 'It doesn’t balance')->assertJsonFragment(['detail' => 'Debits and credits differ by R 1.00. They must be equal.']);
    journal($this->ekasi, '2026-03-02', [['account_id' => $bank, 'debit_minor' => 500], ['account_id' => $capital, 'credit_minor' => 0]])->assertUnprocessable();
    journal($this->ekasi, '2026-03-02', [['account_id' => $bank, 'debit_minor' => 500, 'credit_minor' => 500], ['account_id' => $capital, 'credit_minor' => 0]])->assertUnprocessable();
    journal($this->ekasi, '2025-01-31', [['account_id' => $bank, 'debit_minor' => 5], ['account_id' => $capital, 'credit_minor' => 5]])->assertUnprocessable()->assertJsonPath('title', 'Before the books start');
    $julocodeBank = $this->ws->within(fn () => Account::query()->where('company_id', $this->ws->companyId('Julocode'))->value('id'));
    expect($julocodeBank)->toBeNull(); // Julocode has no books
    journal($this->ekasi, '2026-03-02', [['account_id' => (string) Str::uuid7(), 'debit_minor' => 5], ['account_id' => $capital, 'credit_minor' => 5]])->assertUnprocessable()->assertJsonPath('title', 'Unknown account');
    api('GET', 'accounting/journals/'.$first->json('data.id'))->assertOk()->assertJsonPath('data.lines.0.account', '1000 Bank');
    api('GET', 'accounting/journals?company_id='.$this->ekasi.'&q=owner')->assertOk()->assertJsonCount(1, 'data');
});

it('refuses, in the database itself, unbalanced entries, changes and deletions', function (): void {
    $bank = ($this->acc)('1000');
    $capital = ($this->acc)('3000');
    $id = journal($this->ekasi, '2026-03-01', [['account_id' => $bank, 'debit_minor' => 100], ['account_id' => $capital, 'credit_minor' => 100]])->json('data.id');
    $this->ws->within(function () use ($bank, $capital, $id): void {
        $entry = Entry::query()->create(['company_id' => $this->ekasi, 'number' => 'X-1', 'date' => '2026-03-03', 'kind' => 'manual', 'memo' => 'sneaky', 'total_minor' => 100]);
        $row = fn (string $account, int $d, int $c, int $p): array => ['id' => (string) Str::uuid7(), 'group_id' => $entry->group_id, 'company_id' => $this->ekasi, 'entry_id' => $entry->id,
            'account_id' => $account, 'date' => '2026-03-03', 'debit_minor' => $d, 'credit_minor' => $c, 'position' => $p];
        $tries = [
            fn () => Line::query()->insert([$row($bank, 100, 0, 0), $row($capital, 0, 90, 1)]),
            fn () => Line::query()->where('entry_id', $id)->update(['debit_minor' => 999]),
            fn () => Line::query()->where('entry_id', $id)->delete(),
            fn () => Entry::query()->whereKey($id)->update(['memo' => 'changed']),
            fn () => Entry::query()->whereKey($id)->delete(),
        ];
        foreach ($tries as $try) {
            DB::beginTransaction();
            expect($try)->toThrow(QueryException::class);
            DB::rollBack();
        }
    });
});

it('respects closed months, in the service and in the database', function (): void {
    $bank = ($this->acc)('1000');
    $capital = ($this->acc)('3000');
    api('POST', 'accounting/books/close', ['company_id' => $this->ekasi, 'through' => '2026-06-30'])->assertOk();
    journal($this->ekasi, '2026-06-15', [['account_id' => $bank, 'debit_minor' => 100], ['account_id' => $capital, 'credit_minor' => 100]])->assertConflict()->assertJsonPath('title', 'That month is closed');
    $this->ws->within(function (): void {
        DB::beginTransaction();
        expect(fn () => Entry::query()->create(['company_id' => $this->ekasi, 'number' => 'X-2', 'date' => '2026-06-15', 'kind' => 'manual', 'memo' => 'x', 'total_minor' => 1]))->toThrow(QueryException::class);
        DB::rollBack();
    });
});

it('puts mistakes right with a reversal that points back, dated today when the month is closed', function (): void {
    $bank = ($this->acc)('1000');
    $rent = ($this->acc)('6500');
    $id = journal($this->ekasi, '2026-05-10', [['account_id' => $rent, 'debit_minor' => 800_000], ['account_id' => $bank, 'credit_minor' => 800_000]], 'May rent')->json('data.id');
    api('POST', 'accounting/books/close', ['company_id' => $this->ekasi, 'through' => '2026-05-31'])->assertOk();
    api('POST', "accounting/journals/{$id}/reverse", [])->assertUnprocessable();
    $rev = api('POST', "accounting/journals/{$id}/reverse", ['reason' => 'Paid twice by mistake'])->assertCreated()
        ->assertJsonPath('data.kind', 'reversal')->assertJsonPath('data.date', '2026-12-24')->assertJsonPath('data.lines.0.credit_minor', 800_000);
    api('GET', "accounting/journals/{$id}")->assertJsonPath('data.reversed', true)->assertJsonPath('data.reversed_by.number', $rev->json('data.number'));
    api('POST', "accounting/journals/{$id}/reverse", ['reason' => 'Again please'])->assertConflict();
});

it('brings in opening balances, putting the difference in Opening balances, and replaces them cleanly', function (): void {
    $bank = ($this->acc)('1000');
    $debtors = ($this->acc)('1100');
    $creditors = ($this->acc)('2000');
    $r = api('PUT', 'accounting/opening-balances', ['company_id' => $this->ekasi, 'balances' => [
        ['account_id' => $bank, 'amount_minor' => 5_000_000], ['account_id' => $debtors, 'amount_minor' => 2_000_000], ['account_id' => $creditors, 'amount_minor' => -1_500_000],
    ]])->assertOk()->assertJsonPath('data.kind', 'opening')->assertJsonPath('data.date', '2025-02-28');
    expect(collect($r->json('data.lines'))->firstWhere('account', '3900 Opening balances')['credit_minor'])->toBe(5_500_000);
    api('PUT', 'accounting/opening-balances', ['company_id' => $this->ekasi, 'balances' => [['account_id' => $bank, 'amount_minor' => 6_000_000]]])->assertOk();
    $tb = api('GET', 'accounting/trial-balance?company_id='.$this->ekasi.'&as_at=2026-12-24')->assertOk()->assertJsonPath('data.balanced', true);
    expect(collect($tb->json('data.rows'))->firstWhere('code', '1000')['debit_minor'])->toBe(6_000_000)
        ->and(collect($tb->json('data.rows'))->firstWhere('code', '1100'))->toBeNull();
    expect($this->ws->within(fn () => Entry::query()->where('kind', 'opening')->whereNull('reversed_by_id')->count()))->toBe(1);
});

it('balances the trial balance and rolls earlier years’ profit into retained earnings', function (): void {
    $bank = ($this->acc)('1000');
    $sales = ($this->acc)('4000');
    $rent = ($this->acc)('6500');
    journal($this->ekasi, '2025-06-01', [['account_id' => $bank, 'debit_minor' => 1_000_000], ['account_id' => $sales, 'credit_minor' => 1_000_000]]); // last year
    journal($this->ekasi, '2026-04-01', [['account_id' => $bank, 'debit_minor' => 300_000], ['account_id' => $sales, 'credit_minor' => 300_000]]);
    journal($this->ekasi, '2026-04-02', [['account_id' => $rent, 'debit_minor' => 100_000], ['account_id' => $bank, 'credit_minor' => 100_000]]);
    $rows = collect(api('GET', 'accounting/trial-balance?company_id='.$this->ekasi.'&as_at=2026-12-24')->assertJsonPath('data.balanced', true)
        ->assertJsonPath('data.year_from', '2026-03-01')->json('data.rows'))->keyBy('code');
    expect($rows['4000']['credit_minor'])->toBe(300_000)->and($rows['3100']['credit_minor'])->toBe(1_000_000)->and($rows['1000']['debit_minor'])->toBe(1_200_000);

    $ledger = api('GET', "accounting/accounts/{$bank}/ledger?from=2026-04-01&to=2026-04-30")->assertOk();
    expect($ledger->json('data.opening_minor'))->toBe(1_000_000)->and($ledger->json('data.closing_minor'))->toBe(1_200_000)
        ->and($ledger->json('data.lines.1.balance_minor'))->toBe(1_200_000);
    // An account with amounts keeps its type.
    $own = api('POST', 'accounting/accounts', ['company_id' => $this->ekasi, 'code' => '6460', 'name' => 'Fuel', 'type' => 'expense', 'subtype' => 'expense'])->json('data.id');
    journal($this->ekasi, '2026-04-03', [['account_id' => $own, 'debit_minor' => 1], ['account_id' => $bank, 'credit_minor' => 1]]);
    api('PUT', "accounting/accounts/{$own}", ['type' => 'asset', 'subtype' => 'current_asset'])->assertConflict();
});

it('lets only people allowed post, and keeps journals inside the company and workspace', function (): void {
    $bank = ($this->acc)('1000');
    $capital = ($this->acc)('3000');
    $id = journal($this->ekasi, '2026-03-01', [['account_id' => $bank, 'debit_minor' => 100], ['account_id' => $capital, 'credit_minor' => 100]])->json('data.id');
    $admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    actAs($this->ws, $admin);
    api('GET', 'accounting/trial-balance?company_id='.$this->ekasi)->assertOk();
    journal($this->ekasi, '2026-03-01', [['account_id' => $bank, 'debit_minor' => 100], ['account_id' => $capital, 'credit_minor' => 100]])->assertForbidden();
    api('POST', "accounting/journals/{$id}/reverse", ['reason' => 'Not allowed'])->assertForbidden();
    actAs($this->ws, $this->ws->addMember('company_member', 'Ekasi iT Solutions'));
    api('GET', "accounting/journals/{$id}")->assertForbidden();
    api('GET', "accounting/accounts/{$bank}/ledger")->assertForbidden();

    $other = Workspace::create('Other Group');
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "accounting/journals/{$id}")->assertNotFound();
    api('POST', "accounting/journals/{$id}/reverse", ['reason' => 'Cross tenant'])->assertNotFound();
    api('GET', "accounting/accounts/{$bank}/ledger")->assertNotFound();
});
