<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\BankFeed;
use App\Modules\Accounting\Models\BankLine;
use App\Modules\Audit\Models\AuditEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 33C (ADR-0092): reconciling a month, and bank feeds through Stitch.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2026-12-24 10:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    $this->bank = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'fnb', 'name' => 'FNB Business', 'number_last4' => '4417'])->json('data.id');
    $this->acc = fn (string $code): string => (string) $this->ws->within(fn () => DB::table('acc_accounts')->where('company_id', $this->ekasi)->where('code', $code)->value('id'));
    actAs($this->ws, $this->finance);
});

function statementIn(string $bank, string $csv): array
{
    return test()->post(test()->ws->url("accounting/bank-accounts/{$bank}/import"), ['file' => UploadedFile::fake()->createWithContent('s.csv', "Date,Amount,Balance,Description\n".$csv)],
        ['Origin' => test()->origin, 'Accept' => 'application/json'])->assertCreated()->json('data');
}

it('reconciles a month: what the bank says, what the books say, and what explains the gap; then signs it off', function (): void {
    // Opening balance R 10 000 in the books, and the bank agrees before November.
    api('PUT', 'accounting/opening-balances', ['company_id' => $this->ekasi, 'balances' => [['account_id' => ($this->acc)('1000'), 'amount_minor' => 1000000]]])->assertOk();
    statementIn($this->bank, "2026/11/05,-125.00,9875.00,SERVICE FEE\n2026/11/20,2000.00,11875.00,DEPOSIT JULOCODE\n");
    // A cheque written on 28 Nov is in the books but not on the statement yet.
    api('POST', 'accounting/journals', ['company_id' => $this->ekasi, 'date' => '2026-11-28', 'memo' => 'Cheque 0012 to Plant Hire',
        'lines' => [['account_id' => ($this->acc)('6900'), 'debit_minor' => 50000], ['account_id' => ($this->acc)('1000'), 'credit_minor' => 50000]]])->assertCreated();

    $m = api('GET', "accounting/bank-accounts/{$this->bank}/months/2026-11")->assertOk()->json('data');
    expect($m)->toMatchArray(['statement_balance_minor' => 1187500, 'statement_balance_from' => 'statement', 'books_balance_minor' => 950000, 'to_match' => 2,
        'unpresented_minor' => -50000, 'difference_minor' => 0, 'reconciled' => false]);
    expect($m['unpresented'][0]['memo'])->toBe('Cheque 0012 to Plant Hire');
    api('POST', "accounting/bank-accounts/{$this->bank}/months/2026-11/sign-off")->assertUnprocessable()->assertJsonPath('detail', '2 lines are still to match up to the end of November 2026.');

    $fee = (string) api('GET', "accounting/bank-accounts/{$this->bank}/lines?search=FEE")->json('data.0.id');
    $dep = (string) api('GET', "accounting/bank-accounts/{$this->bank}/lines?search=DEPOSIT")->json('data.0.id');
    api('POST', "accounting/bank-lines/{$fee}/match", ['type' => 'account', 'account_id' => ($this->acc)('6100')])->assertOk();
    api('POST', "accounting/bank-lines/{$dep}/match", ['type' => 'account', 'account_id' => ($this->acc)('4000')])->assertOk();

    $m = api('GET', "accounting/bank-accounts/{$this->bank}/months/2026-11")->json('data');
    expect($m)->toMatchArray(['books_balance_minor' => 1137500, 'to_match' => 0, 'difference_minor' => 0, 'reconciled' => true, 'matched' => 2]);
    api('POST', "accounting/bank-accounts/{$this->bank}/months/2026-11/sign-off", ['note' => 'Checked against the PDF'])->assertCreated()
        ->assertJsonPath('data.signed.statement_balance_minor', 1187500)->assertJsonPath('data.signed.note', 'Checked against the PDF');
    api('POST', "accounting/bank-accounts/{$this->bank}/months/2026-11/sign-off")->assertConflict();
    expect(api('GET', "accounting/bank-accounts/{$this->bank}/months")->json('data.0'))->toMatchArray(['month' => '2026-11', 'signed' => true, 'reconciled' => true]);

    // A signed-off month can't be changed by matching; only an owner takes the sign-off back, with a reason.
    api('POST', "accounting/bank-lines/{$fee}/unmatch")->assertConflict();
    api('POST', "accounting/bank-accounts/{$this->bank}/months/2026-11/undo", ['reason' => 'Found a missing fee'])->assertForbidden();
    actAs($this->ws, $this->ws->owner);
    api('POST', "accounting/bank-accounts/{$this->bank}/months/2026-11/undo", ['reason' => 'Found a missing fee'])->assertOk()->assertJsonPath('data.signed', null);
    expect($this->ws->within(fn () => AuditEvent::query()->whereIn('action', ['accounting.bank_month.signed_off', 'accounting.bank_month.reopened'])->count()))->toBe(2);
});

it('shows the gap when the bank and books disagree, and takes a typed balance when the file has none', function (): void {
    $this->post($this->ws->url("accounting/bank-accounts/{$this->bank}/import"), ['file' => UploadedFile::fake()->createWithContent('s.csv', "Date,Amount,Description\n2026/12/02,-300.00,TELKOM\n")],
        ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertCreated();
    $line = (string) api('GET', "accounting/bank-accounts/{$this->bank}/lines")->json('data.0.id');
    api('POST', "accounting/bank-lines/{$line}/match", ['type' => 'account', 'account_id' => ($this->acc)('6300')])->assertOk();

    expect(api('GET', "accounting/bank-accounts/{$this->bank}/months/2026-12")->json('data'))->toMatchArray(['statement_balance_minor' => null, 'difference_minor' => null]);
    api('POST', "accounting/bank-accounts/{$this->bank}/months/2026-12/sign-off")->assertUnprocessable()->assertJsonPath('title', 'What does the statement say?');
    expect(api('GET', "accounting/bank-accounts/{$this->bank}/months/2026-12?statement_balance_minor=-25000")->json('data.difference_minor'))->toBe(5000);
    api('POST', "accounting/bank-accounts/{$this->bank}/months/2026-12/sign-off", ['statement_balance_minor' => -25000])->assertUnprocessable()
        ->assertJsonPath('detail', 'The bank and the books are R 50.00 apart at the end of December 2026.');
    api('POST', "accounting/bank-accounts/{$this->bank}/months/2026-12/sign-off", ['statement_balance_minor' => -30000])->assertCreated();
});

it('connects Stitch under Integrations and links a bank feed that brings transactions in and matches them', function (): void {
    Http::fake([
        'secure.stitch.money/connect/token' => Http::sequence()
            ->push(['access_token' => 'client-token', 'expires_in' => 3600])
            ->push(['access_token' => 'user-1', 'refresh_token' => 'refresh-1', 'expires_in' => 900])
            ->push(['access_token' => 'user-2', 'refresh_token' => 'refresh-2', 'expires_in' => 900])
            ->push(['error' => 'invalid_grant'], 400),
        'api.stitch.money/graphql' => Http::response(['data' => ['user' => ['bankAccounts' => [
            ['id' => 'acc-other', 'name' => 'Savings', 'accountNumber' => '62000009999', 'transactions' => ['edges' => []]],
            ['id' => 'acc-fnb', 'name' => 'Business Cheque', 'accountNumber' => '62000004417', 'transactions' => ['edges' => [
                ['node' => ['id' => 'tx1', 'amount' => ['quantity' => '-125.00'], 'reference' => null, 'description' => 'SERVICE FEE', 'date' => '2026-12-20T00:00:00Z', 'runningBalance' => ['quantity' => '9875.00']]],
                ['node' => ['id' => 'tx2', 'amount' => ['quantity' => '-1299.00'], 'reference' => 'DO123', 'description' => 'DEBIT ORDER TELKOM', 'date' => '2026-12-21', 'runningBalance' => ['quantity' => '8576.00']]],
            ]]],
        ]]]]),
    ]);
    actAs($this->ws, $this->ws->owner);
    expect(api('GET', "accounting/bank-accounts/{$this->bank}/feed")->json('data'))->toMatchArray(['available' => false, 'feed' => null]);
    $keys = ['client_id' => 'test-'.str_repeat('a', 12), 'client_secret' => implode('', ['sec', 'ret-', 'value']), 'mode' => 'test'];
    api('PUT', 'integrations/stitch', ['company_id' => $this->ekasi, 'values' => $keys])->assertOk()->assertJsonPath('data.status', 'connected');
    api('POST', 'accounting/bank-rules', ['company_id' => $this->ekasi, 'name' => 'Telkom', 'contains' => 'TELKOM', 'direction' => 'out', 'account_id' => ($this->acc)('6300'), 'vat' => true])->assertCreated();

    $url = api('POST', "accounting/bank-accounts/{$this->bank}/feed/connect", ['redirect_uri' => $this->origin.'/accounting/bank-feed'])->assertOk()->json('data.url');
    expect($url)->toStartWith('https://secure.stitch.money/connect/authorize?')->toContain('code_challenge_method=S256')->toContain('scope=openid%20offline_access%20accounts%20transactions%20balances');
    api('POST', "accounting/bank-accounts/{$this->bank}/feed/connect", ['redirect_uri' => 'https://evil.example/accounting/bank-feed'])->assertUnprocessable();
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

    api('POST', 'accounting/bank-feed/complete', ['code' => 'the-code', 'state' => str_repeat('x', 40)])->assertUnprocessable();
    $done = api('POST', 'accounting/bank-feed/complete', ['code' => 'the-code', 'state' => $q['state']])->assertOk()->json('data');
    expect($done)->toMatchArray(['bank_account_id' => $this->bank, 'added' => 2, 'auto_matched' => 1]);
    Http::assertSent(fn ($r) => $r->url() === 'https://secure.stitch.money/connect/token' && ($r['grant_type'] ?? null) === 'authorization_code' && strlen((string) ($r['code_verifier'] ?? '')) === 64);
    $feed = $this->ws->within(fn () => BankFeed::query()->first());
    expect($feed->refresh_token)->toBe('refresh-1')->and($feed->external_account_id)->toBe('acc-fnb')
        ->and($this->ws->within(fn () => DB::table('acc_bank_feeds')->value('refresh_token')))->not->toContain('refresh-1');

    // Fetching again: the refresh token is swapped, and nothing comes in twice.
    api('POST', "accounting/bank-accounts/{$this->bank}/feed/sync")->assertOk()->assertJsonPath('data.added', 0);
    expect($this->ws->within(fn () => BankFeed::query()->value('refresh_token')))->toBe('refresh-2');
    // The bank asks to sign in again: the feed says so.
    api('POST', "accounting/bank-accounts/{$this->bank}/feed/sync")->assertStatus(401);
    expect(api('GET', "accounting/bank-accounts/{$this->bank}/feed")->json('data.feed'))->toMatchArray(['status' => 'reconnect']);
    expect($this->ws->within(fn () => BankLine::query()->count()))->toBe(2);

    api('DELETE', "accounting/bank-accounts/{$this->bank}/feed")->assertNoContent();
    expect(DB::table('acc_bank_feed_runs')->count())->toBe(0);
});

it('fetches due feeds on the schedule without anyone running anything', function (): void {
    Http::fake([
        'secure.stitch.money/connect/token' => Http::response(['access_token' => 'u', 'refresh_token' => 'r-next']),
        'api.stitch.money/graphql' => Http::response(['data' => ['user' => ['bankAccounts' => [['id' => 'acc-fnb', 'accountNumber' => '4417', 'transactions' => ['edges' => [
            ['node' => ['id' => 'tx9', 'amount' => ['quantity' => '500.00'], 'description' => 'DEPOSIT', 'date' => '2026-12-23']],
        ]]]]]]]),
    ]);
    $feed = $this->ws->within(fn () => BankFeed::query()->create(['company_id' => $this->ekasi, 'bank_account_id' => $this->bank, 'provider' => 'stitch', 'refresh_token' => 'r1', 'status' => 'connected']));
    DB::table('acc_bank_feed_runs')->insert(['feed_id' => $feed->id, 'group_id' => $this->ws->group->id, 'next_run_at' => now()->subMinute()]);
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'integrations/stitch', ['company_id' => $this->ekasi, 'values' => ['client_id' => 'test-'.str_repeat('b', 12), 'client_secret' => 'x'.'y', 'mode' => 'test']])->assertOk();

    $this->artisan('accounting:sync-bank-feeds')->assertSuccessful();
    expect($this->ws->within(fn () => BankLine::query()->where('description', 'DEPOSIT')->count()))->toBe(1);
    expect(DB::table('acc_bank_feed_runs')->value('next_run_at'))->toBeGreaterThan(now()->addHours(5)->toDateTimeString());
    expect(collect(app(Schedule::class)->events())->contains(fn ($e) => str_contains((string) $e->command, 'accounting:sync-bank-feeds')))->toBeTrue();
});

it('keeps reconciliations and feeds inside the company and group', function (): void {
    statementIn($this->bank, "2026/11/05,-125.00,9875.00,SERVICE FEE\n");
    $staff = $this->ws->addMember('company_member', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('GET', "accounting/bank-accounts/{$this->bank}/months")->assertForbidden();
    api('POST', "accounting/bank-accounts/{$this->bank}/months/2026-11/sign-off")->assertForbidden();
    api('POST', "accounting/bank-accounts/{$this->bank}/feed/connect", ['redirect_uri' => $this->origin.'/accounting/bank-feed'])->assertForbidden();

    $other = Workspace::create('Other Group', ['Other Co']);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "accounting/bank-accounts/{$this->bank}/months/2026-11")->assertNotFound();
    api('GET', "accounting/bank-accounts/{$this->bank}/feed")->assertNotFound();
    expect($other->within(fn () => DB::table('acc_bank_reconciliations')->count() + DB::table('acc_bank_feeds')->count()))->toBe(0);
    Cache::flush();
});
