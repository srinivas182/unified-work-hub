<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\Line;
use App\Modules\Expenses\Notifications\ExpenseNews;
use App\Support\Ai\DocumentReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/*
 * Sprint 43C (ADR-0123): expense claims. The done-when: an expense is
 * claimed and approved.
 */

final class ExpensesTestReader implements DocumentReader
{
    public int $reads = 0;

    public function available(): bool
    {
        return true;
    }

    public function read(string $system, string $prompt, string $mime, string $bytes, int $maxTokens = 2000): string
    {
        $this->reads++;

        return '{"merchant": "Builders Warehouse Rivonia", "date": "2026-12-22", "total": 1149.99, "vat": 150.00, "category": "materials"}';
    }
}

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Storage::fake('local');
    $this->travelTo('2026-12-24 10:00:00');
    $this->reader = new ExpensesTestReader;
    app()->instance(DocumentReader::class, $this->reader);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    $this->lerato = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('PUT', "companies/{$this->ekasi}/modules/expenses", ['on' => true])->assertOk();
    actAs($this->ws, $this->thabo);
});

/** A staff record for Thabo with Lerato as his manager, so his claims go to her first. */
function expenseManager(object $t): void
{
    actAs($t->ws, $t->ws->owner);
    $id = api('POST', 'staff', ['company_id' => $t->ekasi, 'full_name' => $t->thabo->name, 'job_title' => 'Technician', 'start_date' => '2025-01-06', 'manager_id' => $t->lerato->id])
        ->assertCreated()->json('data.record.id');
    $t->ws->within(fn () => DB::table('staff_records')->where('id', $id)->update(['user_id' => $t->thabo->id]));
    actAs($t->ws, $t->thabo);
}

function decideExpense(object $t, object $who, string $decision, ?string $comment = null): void
{
    actAs($t->ws, $who);
    $request = collect(api('GET', 'approvals')->json('data'))->firstWhere('subject_type', 'expense');
    api('POST', "approvals/{$request['id']}/decide", ['decision' => $decision] + ($comment !== null ? ['comment' => $comment] : []))->assertOk();
}

it('claims an expense from a photo of the slip, and the manager approves it (the done-when)', function (): void {
    expenseManager($this);
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Network cabling for Orlando Clinic'])->assertCreated()->json('data');

    $r = api('POST', 'expenses/receipts', ['company_id' => $this->ekasi, 'file' => UploadedFile::fake()->image('slip.jpg', 60, 120)])->assertCreated()->json('data');
    expect($r['suggestion'])->toBe(['merchant' => 'Builders Warehouse Rivonia', 'spent_on' => '2026-12-22', 'amount_minor' => 114999, 'vat_minor' => 15000, 'category' => 'materials'])
        ->and($this->reader->reads)->toBe(1);

    $c = api('POST', 'expenses', ['company_id' => $this->ekasi, 'spent_on' => '2026-12-22', 'merchant' => 'Builders Warehouse Rivonia', 'category' => 'materials',
        'amount_minor' => 114999, 'vat_minor' => 15000, 'job_id' => $job['id'], 'receipt' => $r['receipt'], 'receipt_name' => $r['name'], 'description' => 'Trunking and cable ties'])
        ->assertCreated()->json('data');
    expect($c)->toMatchArray(['status' => 'submitted', 'category_label' => 'Materials and tools', 'has_receipt' => true, 'can_withdraw' => true])
        ->and($c['job']['title'])->toBe('Network cabling for Orlando Clinic');

    // It waits for Lerato (his manager), who can open it with the receipt; the owner hasn't been asked first.
    actAs($this->ws, $this->lerato);
    $waiting = collect(api('GET', 'approvals')->json('data'))->firstWhere('subject_type', 'expense');
    expect($waiting)->toMatchArray(['title' => "Expense: Materials and tools at Builders Warehouse Rivonia, {$this->thabo->name}", 'amount' => 114999, 'waiting_for_me' => true])
        ->and($waiting['source'])->toBe(['module' => 'expenses', 'id' => $c['id']]);
    $seen = api('GET', "expenses/{$c['id']}")->assertOk()->json('data');
    $this->withHeader('Origin', $this->origin)->get($seen['receipt']['url'])->assertOk();

    decideExpense($this, $this->lerato, 'approve');
    actAs($this->ws, $this->thabo);
    expect(api('GET', "expenses/{$c['id']}")->json('data.status'))->toBe('approved');
    Notification::assertSentTo($this->thabo, ExpenseNews::class, fn ($n) => $n->sentence() === 'Approved: Materials and tools at Builders Warehouse Rivonia on 22 Dec, R 1 149.99. It will be paid back to you.');
    expect(api('GET', "expenses?company_id={$this->ekasi}")->json('summary'))->toMatchArray(['to_pay_minor' => 114999, 'waiting_count' => 0]);
});

it('records approved claims in the books and pays them back from the bank', function (): void {
    actAs($this->ws, $this->ws->owner);
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    actAs($this->ws, $this->thabo);
    $r = api('POST', 'expenses/receipts', ['company_id' => $this->ekasi, 'file' => UploadedFile::fake()->image('slip.jpg')])->json('data');
    $slip = api('POST', 'expenses', ['company_id' => $this->ekasi, 'spent_on' => '2026-12-22', 'merchant' => 'Builders', 'category' => 'materials', 'amount_minor' => 115000,
        'vat_minor' => 15000, 'receipt' => $r['receipt']])->json('data');
    decideExpense($this, $this->ws->owner, 'approve');
    actAs($this->ws, $this->thabo);
    $fuel = api('POST', 'expenses', ['company_id' => $this->ekasi, 'spent_on' => '2026-12-23', 'merchant' => 'Engen Soweto', 'category' => 'fuel', 'amount_minor' => 65000,
        'vat_minor' => 8478, 'no_receipt_reason' => 'Slip faded'])->assertCreated()->json('data');
    expect($fuel['vat_minor'])->toBe(0); // fuel is zero-rated: no VAT to claim
    decideExpense($this, $this->ws->owner, 'approve');

    $code = fn (string $id): string => (string) $this->ws->within(fn () => Account::query()->whereKey($id)->value('code'));
    $lines = fn (string $kind, string $source): array => $this->ws->within(fn () => Line::query()
        ->whereIn('entry_id', Entry::query()->where('kind', $kind)->where('source_id', $source)->pluck('id'))->get()
        ->map(fn (Line $l): array => [$code($l->account_id), $l->debit_minor, $l->credit_minor])->sortBy(fn ($x) => $x[0])->values()->all());
    expect($lines('expense', $slip['id']))->toBe([['1200', 15000, 0], ['2370', 0, 115000], ['5200', 100000, 0]])
        ->and($lines('expense', $fuel['id']))->toBe([['2370', 0, 65000], ['6450', 65000, 0]]);

    actAs($this->ws, $this->finance);
    $team = api('GET', "expenses?company_id={$this->ekasi}&scope=all")->assertOk()->json();
    expect($team['summary'])->toMatchArray(['to_pay_minor' => 180000, 'to_pay_count' => 2])->and($team['can_pay'])->toBeTrue();
    api('POST', 'expenses/pay', ['company_id' => $this->ekasi, 'ids' => [$slip['id'], $fuel['id']], 'paid_on' => '2026-12-24', 'reference' => 'EFT 24 Dec'])
        ->assertOk()->assertJsonPath('data', ['paid' => 2, 'total_minor' => 180000]);
    expect($lines('expense_paid', $slip['id']))->toBe([['1000', 0, 115000], ['2370', 115000, 0]]);
    Notification::assertSentTo($this->thabo, ExpenseNews::class, fn ($n) => $n->kind === 'paid');
    api('POST', 'expenses/pay', ['company_id' => $this->ekasi, 'ids' => [$slip['id']], 'paid_on' => '2026-12-24'])->assertStatus(409)
        ->assertJsonPath('detail', 'These claims are already marked paid. Nothing was changed.');
    // Pressed twice: still paid once in the books.
    expect($lines('expense_paid', $slip['id']))->toBe([['1000', 0, 115000], ['2370', 115000, 0]]);
});

it('claims kilometres at the company rate, asks for a slip or a reason, and catches a claim made twice', function (): void {
    $km = api('POST', 'expenses', ['company_id' => $this->ekasi, 'kind' => 'km', 'spent_on' => '2026-12-23', 'km' => 42.5, 'description' => 'Office to Dlamini Logistics, Randburg, and back'])
        ->assertCreated()->json('data');
    expect($km)->toMatchArray(['km' => 42.5, 'rate_minor' => 495, 'amount_minor' => 21038, 'vat_minor' => 0, 'category' => 'km']);
    api('POST', 'expenses', ['company_id' => $this->ekasi, 'kind' => 'km', 'spent_on' => '2026-12-23', 'km' => 10])->assertUnprocessable()->assertJsonValidationErrors('description');

    api('POST', 'expenses', ['company_id' => $this->ekasi, 'spent_on' => '2026-12-23', 'category' => 'tolls_parking', 'amount_minor' => 4500])
        ->assertUnprocessable()->assertJsonPath('errors.receipt.0', 'Add a photo of the slip, or say why there isn’t one.');
    api('POST', 'expenses', ['company_id' => $this->ekasi, 'spent_on' => '2027-01-02', 'category' => 'other', 'amount_minor' => 100, 'no_receipt_reason' => 'x'])
        ->assertUnprocessable()->assertJsonValidationErrors('spent_on');
    api('POST', 'expenses', ['company_id' => $this->ekasi, 'spent_on' => '2026-12-23', 'category' => 'phone', 'amount_minor' => 1000, 'vat_minor' => 500, 'no_receipt_reason' => 'x'])
        ->assertUnprocessable()->assertJsonValidationErrors('vat_minor');

    $first = ['company_id' => $this->ekasi, 'spent_on' => '2026-12-23', 'merchant' => 'Gautrain', 'category' => 'travel', 'amount_minor' => 4500, 'no_receipt_reason' => 'Paid by card at the gate'];
    api('POST', 'expenses', $first)->assertCreated();
    api('POST', 'expenses', $first)->assertStatus(409)->assertJsonPath('detail', 'You already claimed R 45 on 23 Dec at Gautrain. Claim it again?');
    api('POST', 'expenses', [...$first, 'confirm_duplicate' => true])->assertCreated();

    // The owner sets the company's rate; others can't.
    api('PUT', 'expenses/settings', ['company_id' => $this->ekasi, 'km_rate_minor' => 450])->assertForbidden();
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'expenses/settings', ['company_id' => $this->ekasi, 'km_rate_minor' => 450, 'receipt_over_minor' => 10000])->assertOk()
        ->assertJsonPath('data.km_rate_minor', 450)->assertJsonPath('data.sars_km_rate_minor', 495);
    actAs($this->ws, $this->thabo);
    api('POST', 'expenses', ['company_id' => $this->ekasi, 'spent_on' => '2026-12-24', 'category' => 'tolls_parking', 'amount_minor' => 4500])->assertCreated();
});

it('tells the person why it was turned down, lets them take back a waiting claim, and keeps claims private', function (): void {
    $c = api('POST', 'expenses', ['company_id' => $this->ekasi, 'spent_on' => '2026-12-20', 'merchant' => 'Spur', 'category' => 'meals', 'amount_minor' => 48000,
        'vat_minor' => 6260, 'no_receipt_reason' => 'Lost it'])->json('data');
    expect($c['vat_minor'])->toBe(0); // VAT on meals can't be claimed back
    decideExpense($this, $this->ws->owner, 'reject', 'Team lunches come from the welfare budget');
    actAs($this->ws, $this->thabo);
    expect(api('GET', "expenses/{$c['id']}")->json('data'))->toMatchArray(['status' => 'declined', 'reason' => 'Team lunches come from the welfare budget']);
    Notification::assertSentTo($this->thabo, ExpenseNews::class, fn ($n) => str_contains($n->sentence(), 'Not approved: Meals and refreshments at Spur on 20 Dec, R 480 (Team lunches'));

    $w = api('POST', 'expenses', ['company_id' => $this->ekasi, 'spent_on' => '2026-12-21', 'category' => 'stationery', 'amount_minor' => 2300, 'no_receipt_reason' => 'Small'])->json('data');
    api('POST', "expenses/{$w['id']}/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn');
    actAs($this->ws, $this->ws->owner);
    expect(collect(api('GET', 'approvals?status=cancelled')->json('data'))->where('subject_type', 'expense')->count())->toBeLessThanOrEqual(1);

    // Colleagues don't see each other's claims; staff can't see everyone's list.
    actAs($this->ws, $this->lerato);
    api('GET', "expenses/{$c['id']}")->assertNotFound();
    api('GET', "expenses?company_id={$this->ekasi}&scope=all")->assertForbidden();
    actAs($this->ws, $this->finance);
    api('GET', "expenses/{$c['id']}")->assertOk();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $oco = $other->companyId('Other Co');
    $this->withHeader('Origin', 'http://'.$other->host())->putJson($other->url("companies/{$oco}/modules/expenses"), ['on' => true])->assertOk();
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url("expenses/{$c['id']}"))->assertNotFound();
    $other->within(fn () => expect(DB::table('expense_claims')->count())->toBe(0));
});
