<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\BankLine;
use App\Modules\Audit\Models\AuditEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 33A (ADR-0090): bank accounts and statement import.
 */
beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    $this->staff = $this->ws->addMember('company_member', 'Ekasi iT Solutions');
});

function bankBooks(string $company): void
{
    api('POST', 'accounting/books', ['company_id' => $company, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
}

function statement(string $name, string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

function upload(string $path, UploadedFile $file, array $extra = []): TestResponse
{
    return test()->post(test()->ws->url($path), ['file' => $file, ...$extra], ['Origin' => test()->origin, 'Accept' => 'application/json']);
}

const NOVEMBER = "Date,Amount,Balance,Description\n2026/11/03,15000.00,25000.00,ACME CONSTRUCTION INV-0042\n2026/11/05,-50.00,24950.00,CASH WITHDRAWAL FEE\n2026/11/05,-50.00,24900.00,CASH WITHDRAWAL FEE\n";

it('adds bank accounts, linking the first to the books’ Bank account and making a new one after that', function (): void {
    actAs($this->ws, $this->ws->owner);
    bankBooks($this->ekasi);
    $fnb = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'fnb', 'name' => 'FNB Business Cheque', 'number_last4' => '4417'])->assertCreated()->json('data');
    expect($fnb['account']['code'])->toBe('1000')->and($fnb['bank_label'])->toBe('FNB')->and($fnb['summary']['new'])->toBe(0);
    $cap = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'capitec', 'name' => 'Capitec Business savings'])->assertCreated()->json('data');
    expect($cap['account']['code'])->toBe('1010')->and($cap['account']['name'])->toBe('Capitec Business savings');
    api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'fnb', 'name' => 'Again', 'account_id' => $fnb['account']['id']])->assertConflict();
    api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'mybank', 'name' => 'X'])->assertUnprocessable();
    api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'fnb', 'name' => 'X', 'number_last4' => '62123456789'])->assertUnprocessable();
    expect(array_column(api('GET', 'accounting/bank-accounts?company_id='.$this->ekasi)->json('data'), 'name'))->toBe(['Capitec Business savings', 'FNB Business Cheque']);
    expect($this->ws->within(fn () => AuditEvent::query()->where('action', 'accounting.bank_account.added')->count()))->toBe(2);
});

it('previews a statement without saving, then brings in only new lines; the same file again adds nothing', function (): void {
    actAs($this->ws, $this->ws->owner);
    bankBooks($this->ekasi);
    $bank = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'fnb', 'name' => 'FNB Business'])->json('data.id');

    $p = upload("accounting/bank-accounts/{$bank}/preview", statement('nov.csv', NOVEMBER))->assertOk()->json('data');
    expect($p['new'])->toBe(3)->and($p['duplicates'])->toBe(0)->and($p['date_from'])->toBe('2026-11-03')->and($p['mapping']['amount'])->toBe(1);
    expect($this->ws->within(fn () => BankLine::query()->count()))->toBe(0);

    $i = upload("accounting/bank-accounts/{$bank}/import", statement('nov.csv', NOVEMBER))->assertCreated()->json('data');
    expect($i['added'])->toBe(3)->and($i['duplicates'])->toBe(0)->and($i['file_name'])->toBe('nov.csv');

    // Same file again, and an overlapping one: only the new line comes in. The two real R50 fees stay two.
    upload("accounting/bank-accounts/{$bank}/import", statement('nov.csv', NOVEMBER))->assertCreated()->assertJsonPath('data.added', 0)->assertJsonPath('data.duplicates', 3);
    $overlap = NOVEMBER."2026/11/20,-300.00,24600.00,TELKOM\n";
    expect(upload("accounting/bank-accounts/{$bank}/preview", statement('nov2.csv', $overlap))->json('data.new'))->toBe(1);
    upload("accounting/bank-accounts/{$bank}/import", statement('nov2.csv', $overlap))->assertJsonPath('data.added', 1);

    $lines = api('GET', "accounting/bank-accounts/{$bank}/lines")->assertOk();
    expect($lines->json('meta.total'))->toBe(4)->and($lines->json('data.0.description'))->toBe('TELKOM');
    expect(api('GET', "accounting/bank-accounts/{$bank}/lines?search=fee")->json('meta.total'))->toBe(2);
    $summary = collect(api('GET', 'accounting/bank-accounts?company_id='.$this->ekasi)->json('data'))->first()['summary'];
    expect($summary)->toMatchArray(['new' => 4, 'last_date' => '2026-11-20', 'statement_balance_minor' => 2460000]);
    expect(api('GET', "accounting/bank-accounts/{$bank}/imports")->json('data'))->toHaveCount(3);
});

it('takes a person’s column choices, refuses files it can’t read, and refuses the wrong kind of file', function (): void {
    actAs($this->ws, $this->ws->owner);
    bankBooks($this->ekasi);
    $bank = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'other', 'name' => 'Other'])->json('data.id');
    // Unknown headers: the columns are guessed from the data itself.
    $odd = "When,What,How much\n2026-11-15,Rent,-100\n";
    upload("accounting/bank-accounts/{$bank}/preview", statement('odd.csv', $odd))->assertOk()->assertJsonPath('data.headers', ['When', 'What', 'How much'])
        ->assertJsonPath('data.lines.0.amount_minor', -10000);
    // Dates written in a way we can't read: we ask, and a person's choice of columns is used.
    $odder = "Code,When,How much\nA,15112026,-100\n";
    upload("accounting/bank-accounts/{$bank}/import", statement('odder.csv', $odder))->assertUnprocessable()->assertJsonPath('detail', 'We couldn’t tell which columns hold the date and the amount. Pick them below.');
    upload("accounting/bank-accounts/{$bank}/import", statement('odd.csv', "Posted,What,Value\n2026-11-16,Rent,abc 1\n2026/11/17,Water,-55\n"), ['mapping' => ['date' => 0, 'description' => 1, 'amount' => 2]])
        ->assertCreated()->assertJsonPath('data.added', 1);
    upload("accounting/bank-accounts/{$bank}/import", UploadedFile::fake()->create('statement.pdf', 10, 'application/pdf'))->assertUnprocessable();
});

it('reads OFX and never brings the same bank transaction in twice', function (): void {
    actAs($this->ws, $this->ws->owner);
    bankBooks($this->ekasi);
    $bank = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'standard', 'name' => 'Standard Bank'])->json('data.id');
    $ofx = "OFXHEADER:100\n<OFX><BANKTRANLIST><STMTTRN><DTPOSTED>20261103<TRNAMT>99.00<FITID>X1<NAME>Same id\n<STMTTRN><DTPOSTED>20261103<TRNAMT>99.00<FITID>X2<NAME>Same id\n</BANKTRANLIST></OFX>";
    upload("accounting/bank-accounts/{$bank}/import", statement('nov.ofx', $ofx))->assertCreated()->assertJsonPath('data.added', 2)->assertJsonPath('data.source', 'ofx');
    upload("accounting/bank-accounts/{$bank}/import", statement('nov.ofx', $ofx))->assertJsonPath('data.added', 0);
});

it('leaves lines out of matching and back again, and removes a whole statement', function (): void {
    actAs($this->ws, $this->ws->owner);
    bankBooks($this->ekasi);
    $bank = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'fnb', 'name' => 'FNB'])->json('data.id');
    $import = upload("accounting/bank-accounts/{$bank}/import", statement('nov.csv', NOVEMBER))->json('data.id');
    $line = api('GET', "accounting/bank-accounts/{$bank}/lines")->json('data.0.id');
    api('POST', "accounting/bank-lines/{$line}/ignore", ['note' => 'Transfer between our own accounts'])->assertOk()->assertJsonPath('data.status', 'ignored');
    expect(api('GET', "accounting/bank-accounts/{$bank}/lines?status=new")->json('meta.total'))->toBe(2);
    api('POST', "accounting/bank-lines/{$line}/restore")->assertOk()->assertJsonPath('data.status', 'new')->assertJsonPath('data.note', null);

    $this->ws->within(fn () => BankLine::query()->whereKey($line)->update(['status' => 'matched']));
    api('POST', "accounting/bank-lines/{$line}/ignore")->assertConflict();
    api('DELETE', "accounting/bank-imports/{$import}")->assertConflict();
    $this->ws->within(fn () => BankLine::query()->whereKey($line)->update(['status' => 'new']));
    api('DELETE', "accounting/bank-imports/{$import}")->assertOk()->assertJsonPath('data.removed', 3);
    expect(api('GET', "accounting/bank-accounts/{$bank}/lines")->json('meta.total'))->toBe(0);
});

it('lets finance bring in statements and staff do nothing', function (): void {
    actAs($this->ws, $this->ws->owner);
    bankBooks($this->ekasi);
    $bank = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'fnb', 'name' => 'FNB'])->json('data.id');
    actAs($this->ws, $this->finance);
    upload("accounting/bank-accounts/{$bank}/import", statement('nov.csv', NOVEMBER))->assertCreated();
    actAs($this->ws, $this->staff);
    api('GET', 'accounting/bank-accounts?company_id='.$this->ekasi)->assertForbidden();
    api('GET', "accounting/bank-accounts/{$bank}/lines")->assertForbidden();
    upload("accounting/bank-accounts/{$bank}/preview", statement('nov.csv', NOVEMBER))->assertForbidden();
});

it('keeps bank lines inside their company and group', function (): void {
    actAs($this->ws, $this->ws->owner);
    bankBooks($this->ekasi);
    bankBooks($this->julocode);
    $bank = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'fnb', 'name' => 'FNB'])->json('data.id');
    upload("accounting/bank-accounts/{$bank}/import", statement('nov.csv', NOVEMBER))->assertCreated();
    $line = api('GET', "accounting/bank-accounts/{$bank}/lines")->json('data.0.id');

    // Finance in Julocode only can't even see that Ekasi's bank exists.
    $julFinance = $this->ws->addMember('finance', 'Julocode');
    actAs($this->ws, $julFinance);
    api('GET', "accounting/bank-accounts/{$bank}/lines")->assertNotFound();
    api('POST', "accounting/bank-lines/{$line}/ignore")->assertNotFound();
    api('GET', 'accounting/bank-accounts?company_id='.$this->ekasi)->assertForbidden();
    expect(api('GET', 'accounting/bank-accounts?company_id='.$this->julocode)->json('data'))->toBe([]);

    // Another group sees nothing at all, even at the database.
    $other = Workspace::create('Other Group', ['Other Co']);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "accounting/bank-accounts/{$bank}/lines")->assertNotFound();
    api('POST', "accounting/bank-lines/{$line}/ignore")->assertNotFound();
    expect($other->within(fn () => DB::table('acc_bank_lines')->count()))->toBe(0)
        ->and($other->within(fn () => DB::table('acc_bank_accounts')->count()))->toBe(0)
        ->and($other->within(fn () => DB::table('acc_bank_imports')->count()))->toBe(0);
});
