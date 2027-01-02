<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\Line;
use App\Modules\Purchasing\Models\PaymentBatchItem;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Modules\Purchasing\Services\InvoiceChecks;
use App\Support\Mail\DocumentEmail;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint R3 (ADR-0169): paying suppliers. What's to pay, approval by amount,
 * bank batches with a bulk payment file, marking paid (by hand, by batch or by
 * a bank line), remittance emails, the books, and every way it can go wrong.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2027-01-04 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->nomsa = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->nomsa);
    $this->rectron = api('POST', 'purchasing/suppliers', ['name' => 'Rectron', 'email' => 'accounts@rectron.example', 'phone' => '011 203 1000',
        'vat_number' => '4987654321', 'company_ids' => [$this->ekasi]])->assertCreated()->json('data');
    checkedBank($this, $this->rectron['id'], '6281 0099 1234');
});

/** New bank details asked for by Nomsa and confirmed by Sipho after phoning. */
function checkedBank(object $t, string $supplierId, string $number): void
{
    actAs($t->ws, $t->nomsa);
    $pending = api('POST', "purchasing/suppliers/{$supplierId}/bank", ['bank' => 'FNB', 'account_holder' => 'Rectron (Pty) Ltd', 'account_number' => $number,
        'branch_code' => '250655', 'account_type' => 'cheque'])->assertCreated()->json('data.pending');
    actAs($t->ws, $t->sipho);
    api('POST', "purchasing/bank-accounts/{$pending['id']}/verify", ['phoned' => true, 'note' => 'Spoke to Pieter'])->assertOk();
    actAs($t->ws, $t->nomsa);
}

/** A confirmed supplier invoice, as if checked in the inbox. */
function confirmedInvoice(object $t, int $rand, string $number, string $due, ?string $company = null, ?string $supplierId = null, array $more = []): SupplierInvoice
{
    $net = (int) round($rand * 100 / 1.15);

    return $t->ws->within(fn () => SupplierInvoice::query()->create([...['company_id' => $company ?? $t->ekasi, 'reference' => 'SI-'.strtoupper(substr(md5($number.($company ?? '')), 0, 6)),
        'status' => SupplierInvoice::CONFIRMED, 'source' => 'upload', 'supplier_id' => $supplierId ?? $t->rectron['id'], 'supplier_name' => 'Rectron', 'invoice_number' => $number,
        'number_key' => InvoiceChecks::numberKey($number), 'invoice_date' => '2026-12-01', 'due_date' => $due, 'vat_charged' => true, 'subtotal_minor' => $net, 'vat_minor' => $rand * 100 - $net,
        'total_minor' => $rand * 100, 'read' => [], 'file_path' => 'x', 'file_name' => 'x.pdf', 'file_mime' => 'application/pdf', 'file_size' => 1, 'confirmed_at' => now()], ...$more]));
}

/** Supplier payments from R10 000 need the company owner. */
function paymentRule(object $t): void
{
    actAs($t->ws, $t->ws->owner);
    api('POST', 'approval-rules', ['name' => 'Supplier payments from R10 000', 'subject_type' => 'supplier_payment', 'min_amount' => 10_000_00,
        'steps' => [['name' => 'Owner', 'approvers' => [['kind' => 'role', 'role' => 'company_owner']]]]])->assertCreated();
    actAs($t->ws, $t->nomsa);
}

function readyToPay(array $ids): array
{
    return api('POST', 'purchasing/to-pay/ready', ['invoice_ids' => $ids])->assertOk()->json('data');
}

function toPayRow(string $id, bool $paid = false): ?array
{
    return collect(api('GET', 'purchasing/to-pay'.($paid ? '?show=paid' : ''))->json($paid ? 'data.paid' : 'data.invoices'))->firstWhere('id', $id);
}

it('shows what is to pay with what is overdue, due this week, and what we owe each supplier by how late', function (): void {
    confirmedInvoice($this, 1150, 'INV-1', '2026-12-20'); // 15 days late
    confirmedInvoice($this, 2300, 'INV-2', '2027-01-08'); // due this week
    confirmedInvoice($this, 500, 'INV-3', '2026-10-01'); // 95 days late
    confirmedInvoice($this, 700, 'INV-J', '2027-01-05', $this->julocode); // another company

    $page = api('GET', "purchasing/to-pay?company_id={$this->ekasi}")->assertOk()->json('data');
    expect($page['totals'])->toMatchArray(['owed_minor' => 395000, 'overdue_minor' => 165000, 'overdue_count' => 2, 'due_week_minor' => 230000, 'due_week_count' => 1])
        ->and($page['counts']['new'])->toBe(3)
        ->and(collect($page['invoices'])->pluck('invoice_number')->all())->toBe(['INV-3', 'INV-1', 'INV-2'])
        ->and($page['invoices'][0])->toMatchArray(['state' => 'new', 'state_words' => 'New', 'overdue' => true, 'days_late' => 95, 'has_bank_details' => true, 'on_hold' => false])
        ->and($page['has_approval_rule'])->toBeFalse()->and($page['can_manage'])->toBeTrue();

    $owed = api('GET', "purchasing/to-pay/suppliers?company_id={$this->ekasi}")->assertOk()->json('data');
    expect($owed['total_minor'])->toBe(395000)
        ->and($owed['buckets'])->toBe(['current' => 230000, 'days_1_30' => 115000, 'days_31_60' => 0, 'days_61_90' => 0, 'days_90_plus' => 50000])
        ->and($owed['suppliers'][0])->toMatchArray(['name' => 'Rectron', 'invoices' => 3, 'oldest_days_late' => 95]);

    // The supplier's page shows the balance.
    expect(api('GET', "purchasing/suppliers/{$this->rectron['id']}")->json('data.balance'))->toMatchArray(['owed_minor' => 395000, 'overdue_minor' => 165000, 'invoices' => 3]);
});

it('lets finance mark small invoices ready and sends big ones for approval, which nobody gives themselves', function (): void {
    paymentRule($this);
    $small = confirmedInvoice($this, 2000, 'INV-S', '2027-01-20');
    $big = confirmedInvoice($this, 50000, 'INV-B', '2027-01-20');
    expect(toPayRow($big->id)['needs_approval'])->toBeTrue()->and(toPayRow($small->id)['needs_approval'])->toBeFalse();

    expect(readyToPay([$small->id, $big->id]))->toMatchArray(['ready' => 1, 'waiting' => 1, 'words' => '1 ready to pay, 1 sent for approval.']);
    expect(toPayRow($big->id)['state_words'])->toBe('Waiting for approval');
    $approvalId = (string) $this->ws->within(fn () => SupplierInvoice::query()->whereKey($big->id)->value('pay_approval_id'));

    // Over the limit it can't be paid or batched before approval.
    api('POST', "purchasing/supplier-invoices/{$big->id}/paid", ['paid_on' => '2027-01-04'])->assertForbidden();
    api('POST', 'purchasing/payment-batches', ['company_id' => $this->ekasi, 'invoice_ids' => [$big->id]])->assertUnprocessable()
        ->assertJsonPath('problems.0.why', 'Rectron invoice INV-B is still waiting for approval.');
    // Whoever asked can't approve it.
    api('POST', "approvals/{$approvalId}/decide", ['decision' => 'approve'])->assertStatus(409);

    actAs($this->ws, $this->thabo);
    api('POST', "approvals/{$approvalId}/decide", ['decision' => 'approve'])->assertOk();
    actAs($this->ws, $this->nomsa);
    expect(toPayRow($big->id)['state'])->toBe('ready');
    // Already ready: says so, changes nothing.
    api('POST', 'purchasing/to-pay/ready', ['invoice_ids' => [$small->id]])->assertStatus(409);
});

it('puts a turned-down payment back with the reason', function (): void {
    paymentRule($this);
    $big = confirmedInvoice($this, 50000, 'INV-B', '2027-01-20');
    readyToPay([$big->id]);
    $approvalId = (string) $this->ws->within(fn () => SupplierInvoice::query()->whereKey($big->id)->value('pay_approval_id'));
    actAs($this->ws, $this->thabo);
    api('POST', "approvals/{$approvalId}/decide", ['decision' => 'reject', 'comment' => 'Wait for the credit note'])->assertOk();
    actAs($this->ws, $this->nomsa);
    expect(toPayRow($big->id))->toMatchArray(['state' => 'new', 'note' => 'Turned down: Wait for the credit note']);
});

it('makes a bank batch, downloads the bank file, locks it at the bank and pays it once, emailing the supplier', function (): void {
    $a = confirmedInvoice($this, 1150, 'INV-77812', '2027-01-10');
    $b = confirmedInvoice($this, 2300, 'INV-77813', '2027-01-12');
    readyToPay([$a->id, $b->id]);

    $batch = api('POST', 'purchasing/payment-batches', ['company_id' => $this->ekasi, 'invoice_ids' => [$a->id, $b->id]])->assertCreated()->json('data');
    expect($batch)->toMatchArray(['number' => 'PB-0001', 'status' => 'open', 'status_words' => 'Not sent yet', 'invoice_count' => 2, 'total_minor' => 345000, 'can_download' => true, 'can_send' => true])
        ->and($batch['invoices'][0]['bank'])->toBe(['bank' => 'FNB', 'account_ending' => '1234']);
    expect(toPayRow($a->id))->toMatchArray(['state' => 'in_batch', 'batch' => ['id' => $batch['id'], 'number' => 'PB-0001', 'status' => 'open']]);
    // In one batch at a time.
    api('POST', 'purchasing/payment-batches', ['company_id' => $this->ekasi, 'invoice_ids' => [$a->id]])->assertUnprocessable()
        ->assertJsonPath('problems.0.why', 'Rectron invoice INV-77812 is already in another bank batch.');

    $csv = $this->withHeader('Origin', $this->origin)->get($this->ws->url("purchasing/payment-batches/{$batch['id']}/bank-file.csv"))->assertOk();
    expect($csv->headers->get('Content-Disposition'))->toContain('Bank payments PB-0001.csv')->and($csv->headers->get('Cache-Control'))->toContain('no-store');
    $rows = array_map('str_getcsv', array_values(array_filter(explode("\n", (string) $csv->getContent()))));
    expect($rows[0])->toBe(['Beneficiary name', 'Bank', 'Branch code', 'Account number', 'Account type', 'Amount', 'Beneficiary reference', 'Our reference'])
        ->and($rows[1])->toBe(['Rectron (Pty) Ltd', 'FNB', '250655', '628100991234', 'Cheque', '1150.00', 'Ekasi iT S INV-77812', 'INV-77812']);

    api('POST', "purchasing/payment-batches/{$batch['id']}/paid", ['paid_on' => '2027-01-04'])->assertStatus(409); // not at the bank yet
    api('POST', "purchasing/payment-batches/{$batch['id']}/sent")->assertOk()->assertJsonPath('data.status', 'sent');
    // At the bank it can't change, and can't be deleted.
    api('DELETE', "purchasing/payment-batches/{$batch['id']}/invoices/{$a->id}")->assertStatus(409);
    api('DELETE', "purchasing/payment-batches/{$batch['id']}")->assertStatus(409);
    api('POST', "purchasing/payment-batches/{$batch['id']}/paid", ['paid_on' => '2027-01-09'])->assertUnprocessable(); // not in the future

    $paid = api('POST', "purchasing/payment-batches/{$batch['id']}/paid", ['paid_on' => '2027-01-04', 'reference' => 'FNB 889911'])->assertOk()->json('data');
    expect($paid)->toMatchArray(['status' => 'paid', 'paid_on' => '2027-01-04', 'bank_reference' => 'FNB 889911', 'invoice_count' => 2]);
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->hasTo('accounts@rectron.example') && $m->noun === 'remittance'
        && str_contains($m->lines[0], 'has paid you R 3 450.00') && str_contains(implode(' ', $m->lines), 'Invoice INV-77813: R 2 300.00'));
    expect(Mail::sent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->noun === 'remittance'))->toHaveCount(1); // one email for both invoices
    expect(toPayRow($a->id, true)['state'])->toBe('paid');

    // Paid can't be paid again, by batch or by hand.
    api('POST', "purchasing/payment-batches/{$batch['id']}/paid", ['paid_on' => '2027-01-04'])->assertStatus(409);
    api('POST', "purchasing/supplier-invoices/{$a->id}/paid", ['paid_on' => '2027-01-04'])->assertStatus(409);
    api('POST', 'purchasing/payment-batches', ['company_id' => $this->ekasi, 'invoice_ids' => [$a->id]])->assertUnprocessable();
    expect($this->ws->within(fn () => SupplierPayment::query()->whereNull('removed_at')->count()))->toBe(2);
});

it('leaves out what the bank did not pay, and lets people take invoices out of a batch or delete it before it is sent', function (): void {
    $a = confirmedInvoice($this, 1150, 'INV-A', '2027-01-10');
    $b = confirmedInvoice($this, 2300, 'INV-B', '2027-01-12');
    $c = confirmedInvoice($this, 400, 'INV-C', '2027-01-12');
    readyToPay([$a->id, $b->id, $c->id]);
    $batch = api('POST', 'purchasing/payment-batches', ['company_id' => $this->ekasi, 'invoice_ids' => [$a->id, $b->id, $c->id]])->json('data');
    $after = api('DELETE', "purchasing/payment-batches/{$batch['id']}/invoices/{$c->id}")->assertOk()->json('data');
    expect($after['invoice_count'])->toBe(2)->and($after['total_minor'])->toBe(345000);
    expect(toPayRow($c->id)['state'])->toBe('ready');

    api('POST', "purchasing/payment-batches/{$batch['id']}/sent")->assertOk();
    api('POST', "purchasing/payment-batches/{$batch['id']}/paid", ['paid_on' => '2027-01-04', 'not_paid_invoice_ids' => [$b->id]])->assertOk()
        ->assertJsonPath('data.invoice_count', 1)->assertJsonPath('data.total_minor', 115000);
    expect(toPayRow($a->id, true)['state'])->toBe('paid')->and(toPayRow($b->id)['state'])->toBe('ready');

    // An open batch can be deleted: its invoices are ready again.
    $second = api('POST', 'purchasing/payment-batches', ['company_id' => $this->ekasi, 'invoice_ids' => [$b->id, $c->id]])->assertCreated()->json('data');
    expect($second['number'])->toBe('PB-0002');
    api('DELETE', "purchasing/payment-batches/{$second['id']}")->assertNoContent();
    expect($this->ws->within(fn () => PaymentBatchItem::query()->where('holds', true)->count()))->toBe(0)->and(toPayRow($b->id)['state'])->toBe('ready');
});

it('holds payment while a bank change waits to be checked, and stops a batch made before the change', function (): void {
    $a = confirmedInvoice($this, 1150, 'INV-A', '2027-01-10');
    $b = confirmedInvoice($this, 900, 'INV-B', '2027-01-10');
    readyToPay([$a->id, $b->id]);
    $batch = api('POST', 'purchasing/payment-batches', ['company_id' => $this->ekasi, 'invoice_ids' => [$a->id]])->json('data');

    // Someone asks to change Rectron's bank account.
    api('POST', "purchasing/suppliers/{$this->rectron['id']}/bank", ['bank' => 'ABSA', 'account_holder' => 'Rectron', 'account_number' => '4077 1234 5555', 'branch_code' => '632005'])->assertCreated();
    expect(toPayRow($b->id))->toMatchArray(['on_hold' => true, 'hold_words' => 'New bank details waiting to be checked']);
    api('POST', "purchasing/supplier-invoices/{$b->id}/paid", ['paid_on' => '2027-01-04'])->assertStatus(409)->assertJsonPath('title', 'On hold: bank details changed');
    api('POST', 'purchasing/payment-batches', ['company_id' => $this->ekasi, 'invoice_ids' => [$b->id]])->assertUnprocessable()
        ->assertJsonPath('problems.0.why', 'Rectron’s new bank details haven’t been checked yet. Confirm the change on the supplier’s page first.');
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url("purchasing/payment-batches/{$batch['id']}/bank-file.csv"))->assertStatus(409);
    api('POST', "purchasing/payment-batches/{$batch['id']}/sent")->assertStatus(409);
    expect(api('GET', "purchasing/payment-batches/{$batch['id']}")->json('data'))->toMatchArray(['can_download' => false, 'can_send' => false]);

    // Once checked, the batch still pays the old account, so it must be made again.
    $pending = api('GET', "purchasing/suppliers/{$this->rectron['id']}")->json('data.bank.pending');
    actAs($this->ws, $this->sipho);
    api('POST', "purchasing/bank-accounts/{$pending['id']}/verify", ['phoned' => true, 'note' => 'Spoke to Pieter'])->assertOk();
    actAs($this->ws, $this->nomsa);
    expect(api('GET', "purchasing/payment-batches/{$batch['id']}")->json('data.problems.0'))->toContain('changed after this batch was made');
    api('DELETE', "purchasing/payment-batches/{$batch['id']}")->assertNoContent();
    $again = api('POST', 'purchasing/payment-batches', ['company_id' => $this->ekasi, 'invoice_ids' => [$a->id]])->assertCreated()->json('data');
    expect($again['invoices'][0]['bank']['bank'])->toBe('ABSA');
});

it('needs the supplier’s bank details before an invoice goes in a batch', function (): void {
    $other = api('POST', 'purchasing/suppliers', ['name' => 'Incredible Connection', 'company_ids' => [$this->ekasi]])->assertCreated()->json('data');
    $i = confirmedInvoice($this, 300, 'IC-1', '2027-01-10', null, $other['id']);
    readyToPay([$i->id]);
    expect(toPayRow($i->id)['has_bank_details'])->toBeFalse();
    api('POST', 'purchasing/payment-batches', ['company_id' => $this->ekasi, 'invoice_ids' => [$i->id]])->assertUnprocessable()
        ->assertJsonPath('detail', 'We don’t have Rectron’s bank details. Add them on the supplier’s page first.');
});

it('marks an invoice paid by hand, posts it to the books, and takes it back', function (): void {
    actAs($this->ws, $this->ws->owner);
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    actAs($this->ws, $this->nomsa);
    $i = confirmedInvoice($this, 1150, 'INV-H', '2027-01-10');
    api('POST', "purchasing/supplier-invoices/{$i->id}/paid", ['paid_on' => '2027-01-09'])->assertUnprocessable();

    $row = api('POST', "purchasing/supplier-invoices/{$i->id}/paid", ['paid_on' => '2027-01-03', 'reference' => 'EFT 123'])->assertOk()->json('data');
    expect($row)->toMatchArray(['state' => 'paid', 'paid_on' => '2027-01-03', 'owed_minor' => 0]);
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->noun === 'remittance' && $m->subjectLine === 'Payment for invoice INV-H');
    $code = fn (string $id): string => (string) $this->ws->within(fn () => Account::query()->whereKey($id)->value('code'));
    $entry = $this->ws->within(fn () => Entry::query()->where('kind', 'supplier_payment')->firstOrFail());
    $lines = $this->ws->within(fn () => Line::query()->where('entry_id', $entry->id)->get()->map(fn (Line $l): array => [$code($l->account_id), $l->debit_minor, $l->credit_minor])->sortBy(fn ($r) => $r[0])->values()->all());
    expect($lines)->toBe([['1000', 0, 115000], ['2000', 115000, 0]]);

    api('POST', "purchasing/supplier-invoices/{$i->id}/undo-paid")->assertOk()->assertJsonPath('data.state', 'ready');
    expect($this->ws->within(fn () => Entry::query()->whereKey($entry->id)->value('reversed_by_id')))->not->toBeNull();
    api('POST', "purchasing/supplier-invoices/{$i->id}/undo-paid")->assertStatus(409);
});

it('pays an invoice from a matched bank statement line, and owes it again when the match is undone', function (): void {
    actAs($this->ws, $this->ws->owner);
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    $bank = api('POST', 'accounting/bank-accounts', ['company_id' => $this->ekasi, 'bank' => 'fnb', 'name' => 'FNB Business'])->json('data.id');
    $i = confirmedInvoice($this, 1150, 'INV-77812', '2027-01-10');
    $this->post($this->ws->url("accounting/bank-accounts/{$bank}/import"), ['file' => UploadedFile::fake()->createWithContent('s.csv', "Date,Amount,Description\n2027/01/03,-1150.00,FNB APP PAYMENT TO RECTRON INV-77812\n")],
        ['Origin' => $this->origin, 'Accept' => 'application/json'])->assertCreated();
    $line = (string) api('GET', "accounting/bank-accounts/{$bank}/lines")->json('data.0.id');
    expect(api('GET', "accounting/bank-lines/{$line}/suggestions")->json('data.0'))->toMatchArray(['type' => 'supplier_invoice', 'ref' => $i->id, 'sure' => true]);
    api('POST', "accounting/bank-lines/{$line}/match", ['type' => 'supplier_invoice', 'ref' => $i->id])->assertOk();

    actAs($this->ws, $this->nomsa);
    expect(toPayRow($i->id, true))->toMatchArray(['state' => 'paid', 'paid_on' => '2027-01-03']);
    expect($this->ws->within(fn () => Entry::query()->where('kind', 'supplier_payment')->count()))->toBe(1); // posted once, by the match
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->noun === 'remittance');
    // It came from the bank, so it's undone in the books, not here.
    api('POST', "purchasing/supplier-invoices/{$i->id}/undo-paid")->assertStatus(409)->assertJsonPath('detail', 'This payment came from a bank statement line. Undo the match in Accounting → Bank instead.');

    actAs($this->ws, $this->ws->owner);
    api('POST', "accounting/bank-lines/{$line}/unmatch")->assertOk();
    actAs($this->ws, $this->nomsa);
    expect(toPayRow($i->id))->toMatchArray(['state' => 'new', 'owed_minor' => 115000]);
});

it('never confirms or pays the same supplier invoice twice', function (): void {
    $first = confirmedInvoice($this, 1150, 'INV-500', '2027-01-10');
    // Two confirmations at the same moment: the database refuses the second.
    expect(fn () => $this->ws->within(fn () => DB::transaction(fn () => $first->replicate()->fill(['reference' => 'SI-SECOND', 'invoice_number' => 'inv 500'])->save())))
        ->toThrow(QueryException::class, 'purchasing_invoices_confirmed_once');
    // The same number in another company is a different invoice.
    confirmedInvoice($this, 1150, 'INV-500', '2027-01-10', $this->julocode);

    // Confirming a copy in the inbox gives the plain reason.
    $copy = confirmedInvoice($this, 1150, 'INV-0500', '2027-01-10', null, null, ['status' => SupplierInvoice::TO_CHECK, 'reference' => 'SI-COPY1', 'confirmed_at' => null]);
    api('POST', "purchasing/supplier-invoices/{$copy->id}/confirm")->assertUnprocessable()
        ->assertJsonPath('detail', "This invoice from Rectron is already in the hub ({$first->reference}). Reject this one instead.");

    // A copy confirmed before this check existed is flagged and can't be paid.
    $old = confirmedInvoice($this, 1150, 'INV-500', '2027-01-10', null, null, ['reference' => 'SI-OLD01', 'duplicate_of' => $first->id]);
    expect(toPayRow($old->id)['copy_of'])->toBe($first->reference);
    api('POST', 'purchasing/to-pay/ready', ['invoice_ids' => [$old->id]])->assertStatus(409)
        ->assertJsonPath('detail', "This invoice from Rectron is already in the hub ({$first->reference}). Pay the first one; ask support to remove this copy.");
    api('POST', "purchasing/supplier-invoices/{$old->id}/paid", ['paid_on' => '2027-01-04'])->assertStatus(409);
});

it('keeps each company’s and each workspace’s payments to themselves', function (): void {
    $mine = confirmedInvoice($this, 1150, 'INV-E', '2027-01-10');
    $theirs = confirmedInvoice($this, 700, 'INV-J', '2027-01-10', $this->julocode);
    readyToPay([$mine->id]);
    $batch = api('POST', 'purchasing/payment-batches', ['company_id' => $this->ekasi, 'invoice_ids' => [$mine->id]])->json('data');

    // Nomsa works for Ekasi only.
    api('GET', "purchasing/to-pay?company_id={$this->julocode}")->assertNotFound();
    api('GET', "purchasing/to-pay/suppliers?company_id={$this->julocode}")->assertNotFound();
    api('POST', 'purchasing/to-pay/ready', ['invoice_ids' => [$theirs->id]])->assertNotFound();
    api('POST', "purchasing/supplier-invoices/{$theirs->id}/paid", ['paid_on' => '2027-01-04'])->assertNotFound();
    api('POST', 'purchasing/payment-batches', ['company_id' => $this->julocode, 'invoice_ids' => [$theirs->id]])->assertNotFound();

    // Staff can't see what's owed, or pay.
    actAs($this->ws, $this->staff);
    api('GET', 'purchasing/to-pay')->assertForbidden();
    api('POST', 'purchasing/to-pay/ready', ['invoice_ids' => [$mine->id]])->assertNotFound();
    api('GET', "purchasing/payment-batches/{$batch['id']}")->assertNotFound();

    // Another workspace sees nothing.
    $other = Workspace::create('Other Group');
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "purchasing/payment-batches/{$batch['id']}")->assertNotFound();
    api('POST', "purchasing/supplier-invoices/{$mine->id}/paid", ['paid_on' => '2027-01-04'])->assertNotFound();
    api('POST', "purchasing/payment-batches/{$batch['id']}/sent")->assertNotFound();
    $this->withHeader('Origin', $this->origin)->getJson($other->url("purchasing/payment-batches/{$batch['id']}/bank-file.csv"))->assertNotFound();
    expect(api('GET', 'purchasing/to-pay')->json('data.invoices'))->toBe([]);
    expect($other->within(fn () => Supplier::query()->count()))->toBe(0);
});
