<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Models\PaymentBatch;
use App\Modules\Purchasing\Models\PaymentBatchItem;
use App\Modules\Purchasing\Models\SupplierBankAccount;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Modules\Purchasing\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bank batches (Sprint R3, ADR-0169). Pick invoices that are ready to pay,
 * make a batch, download the bulk payment file and upload it to the bank.
 * The hub never moves money. "Mark sent to bank" locks the batch; "Mark
 * paid" records every payment in it and emails each supplier once.
 *
 * Safety: an invoice is in one batch at a time (row locks and a unique
 * index); only ready invoices with checked bank details go in; a supplier
 * whose bank details changed since can't be downloaded or sent until the
 * change is checked and the invoice is put in again.
 *
 * The file is one generic CSV that business online banking at FNB, Standard
 * Bank, ABSA, Nedbank and others can import as a bulk payment (see ADR-0169):
 * Beneficiary name, Bank, Branch code, Account number, Account type, Amount,
 * Beneficiary reference, Our reference.
 */
final readonly class PaymentBatches
{
    public function __construct(
        private Payables $payables,
        private PurchasingAccess $purchasing,
        private BankDetails $bank,
        private Numbering $numbering,
        private AuditTrail $audit,
        private People $people,
        private Organisations $organisations,
        private Remittances $remittances,
    ) {}

    /** @return array{batches: list<array<string, mixed>>, company_id: string} */
    public function list(?string $companyId): array
    {
        $company = $this->payables->company($companyId);
        $rows = PaymentBatch::query()->where('company_id', $company)->where('status', '!=', PaymentBatch::CANCELLED)->orderByDesc('created_at')->limit(100)->get();

        return ['company_id' => $company, 'batches' => array_values($rows->map(fn (PaymentBatch $b): array => self::summary($b))->all())];
    }

    /**
     * Makes a batch from invoices that are ready to pay.
     *
     * @param  list<string>  $invoiceIds
     * @return array<string, mixed>
     */
    public function create(string $companyId, array $invoiceIds): array
    {
        $company = $this->payables->company($companyId);
        $this->purchasing->assert(Permissions::PAY, $company, 'You can’t pay this company’s suppliers. Ask an admin to let you.');
        $me = $this->purchasing->userId();
        $ids = array_values(array_unique($invoiceIds));
        sort($ids); // lock in one order, so two people can't deadlock
        try {
            $batch = DB::transaction(function () use ($company, $ids, $me): PaymentBatch {
                $invoices = [];
                foreach ($ids as $id) {
                    $i = $this->payables->lockForPaying($id, Permissions::PAY);
                    if ($i->company_id !== $company) {
                        throw new ProblemException(422, 'other-company', 'One company per batch', 'Every invoice in a batch must be for the same company.');
                    }
                    $invoices[] = $i;
                }
                $status = $this->bank->payingStatus(array_values(array_unique(array_filter(array_map(static fn (SupplierInvoice $i): ?string => $i->supplier_id, $invoices)))));
                $problems = [];
                foreach ($invoices as $i) {
                    $name = $i->supplier_name ?? 'A supplier';
                    $why = match (true) {
                        $i->pay_status === SupplierInvoice::PAY_PAID => "{$name} invoice {$i->invoice_number} is already paid.",
                        $i->pay_status === SupplierInvoice::PAY_IN_BATCH => "{$name} invoice {$i->invoice_number} is already in another bank batch.",
                        $i->pay_status === SupplierInvoice::PAY_WAITING => "{$name} invoice {$i->invoice_number} is still waiting for approval.",
                        $i->pay_status !== SupplierInvoice::PAY_READY => "{$name} invoice {$i->invoice_number} isn’t marked ready to pay yet.",
                        $i->supplier_id === null => "{$name} invoice {$i->invoice_number} has no supplier.",
                        $i->duplicate_of !== null => "{$name} invoice {$i->invoice_number} is a copy of one already in the hub.",
                        ($status[$i->supplier_id]['pending'] ?? false) => "{$name}’s new bank details haven’t been checked yet. Confirm the change on the supplier’s page first.",
                        ($status[$i->supplier_id]['verified'] ?? null) === null => "We don’t have {$name}’s bank details. Add them on the supplier’s page first.",
                        default => null,
                    };
                    if ($why !== null) {
                        $problems[] = ['id' => $i->id, 'why' => $why];
                    }
                }
                if ($problems !== []) {
                    throw new ProblemException(422, 'not-ready', count($problems) === 1 ? 'One invoice can’t go in' : count($problems).' invoices can’t go in', $problems[0]['why'], ['problems' => $problems]);
                }
                $batch = PaymentBatch::query()->create(['company_id' => $company, 'number' => $this->numbering->next($company, 'payment_batch', 'PB-'), 'status' => PaymentBatch::OPEN,
                    'currency' => Payables::CURRENCY, 'created_by' => $me, 'lock_version' => 1]);
                foreach ($invoices as $i) {
                    $account = $status[(string) $i->supplier_id]['verified'] ?? throw new \LogicException('Checked above.');
                    PaymentBatchItem::query()->create(['company_id' => $company, 'batch_id' => $batch->id, 'invoice_id' => $i->id, 'supplier_id' => $i->supplier_id,
                        'bank_account_id' => $account->id, 'amount_minor' => $i->total_minor - $i->paid_minor, 'holds' => true, 'created_at' => Carbon::now()]);
                    $i->forceFill(['pay_status' => SupplierInvoice::PAY_IN_BATCH])->save();
                }
                $this->recount($batch);
                $this->audit->record('purchasing.batch.created', 'payment_batch', $batch->id, $company, ['after' => ['number' => $batch->number, 'invoices' => $batch->item_count, 'total_minor' => $batch->total_minor]]);

                return $batch;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'purchasing_batch_items_one_open')) {
                throw new ProblemException(409, 'in-batch', 'Already in a batch', 'Someone put one of these invoices in another batch a moment ago. Reload and try again.');
            }
            throw $e;
        }

        return $this->show($batch->id);
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        $b = $this->find($id);
        $items = PaymentBatchItem::query()->where('batch_id', $b->id)->where(fn ($q) => $q->where('holds', true)->orWhereIn('outcome', ['paid', 'undone']))->orderBy('created_at')->get();
        $invoices = SupplierInvoice::query()->whereIn('id', $items->pluck('invoice_id'))->get()->keyBy('id');
        $status = $this->bank->payingStatus(array_values(array_unique($items->pluck('supplier_id')->all())));
        $accounts = SupplierBankAccount::query()->whereIn('id', $items->pluck('bank_account_id')->unique()->values())->get()->keyBy('id');
        $names = $this->people->names(array_values(array_filter([$b->created_by, $b->sent_by, $b->paid_by])));
        $rows = [];
        foreach ($items as $item) {
            $i = $invoices[$item->invoice_id] ?? null;
            $account = $accounts[$item->bank_account_id] ?? null;
            $changed = $this->bankChanged($item, $status);
            $rows[] = [
                'invoice_id' => $item->invoice_id, 'supplier' => ['id' => $item->supplier_id, 'name' => ($i instanceof SupplierInvoice ? $i->supplier_name : null) ?? 'Supplier'],
                'invoice_number' => $i?->invoice_number, 'due_date' => $i instanceof SupplierInvoice ? Payables::due($i)->toDateString() : null,
                'amount_minor' => $item->amount_minor, 'paid' => $item->outcome === 'paid',
                'bank' => $account instanceof SupplierBankAccount ? ['bank' => $account->bank, 'account_ending' => $account->account_last4] : null,
                'problem' => $changed,
            ];
        }
        $open = $b->status === PaymentBatch::OPEN;
        $problems = array_values(array_filter(array_column($rows, 'problem')));

        return self::summary($b) + [
            'invoices' => $rows,
            'problems' => $problems,
            'created_by' => $names[$b->created_by] ?? null, 'sent_by' => $b->sent_by !== null ? ($names[$b->sent_by] ?? null) : null,
            'paid_by' => $b->paid_by !== null ? ($names[$b->paid_by] ?? null) : null,
            'can_manage' => $this->purchasing->can(Permissions::PAY, $b->company_id),
            'can_download' => in_array($b->status, [PaymentBatch::OPEN, PaymentBatch::SENT], true) && $problems === [] && $b->item_count > 0,
            'can_change' => $open, 'can_send' => $open && $problems === [] && $b->item_count > 0, 'can_mark_paid' => $b->status === PaymentBatch::SENT,
            'file_columns' => ['Beneficiary name', 'Bank', 'Branch code', 'Account number', 'Account type', 'Amount', 'Beneficiary reference', 'Our reference'],
        ];
    }

    /** @return array<string, mixed> */
    public function removeInvoice(string $batchId, string $invoiceId): array
    {
        $b = DB::transaction(function () use ($batchId, $invoiceId): PaymentBatch {
            $b = $this->lockOpen($batchId);
            $item = PaymentBatchItem::query()->where('batch_id', $b->id)->where('invoice_id', $invoiceId)->where('holds', true)->first()
                ?? throw new ProblemException(404, 'not-found', 'Not in this batch', 'That invoice isn’t in this batch.');
            $item->forceFill(['holds' => false, 'outcome' => 'removed'])->save();
            SupplierInvoice::query()->whereKey($invoiceId)->update(['pay_status' => SupplierInvoice::PAY_READY]);
            $this->recount($b);
            $this->audit->record('purchasing.batch.item_removed', 'payment_batch', $b->id, $b->company_id, ['after' => ['invoice_id' => $invoiceId]]);
            if ($b->item_count === 0) {
                $b->forceFill(['status' => PaymentBatch::CANCELLED])->save();
            }

            return $b;
        });

        return $this->show($b->id);
    }

    /** Deletes an open batch: its invoices are ready to pay again. */
    public function cancel(string $batchId): void
    {
        DB::transaction(function () use ($batchId): void {
            $b = $this->lockOpen($batchId);
            $ids = PaymentBatchItem::query()->where('batch_id', $b->id)->where('holds', true)->pluck('invoice_id')->all();
            PaymentBatchItem::query()->where('batch_id', $b->id)->where('holds', true)->update(['holds' => false, 'outcome' => 'removed']);
            SupplierInvoice::query()->whereIn('id', $ids)->update(['pay_status' => SupplierInvoice::PAY_READY]);
            $b->forceFill(['status' => PaymentBatch::CANCELLED, 'lock_version' => $b->lock_version + 1])->save();
            $this->audit->record('purchasing.batch.cancelled', 'payment_batch', $b->id, $b->company_id, ['after' => ['number' => $b->number, 'invoices' => count($ids)]]);
        });
    }

    /**
     * The bulk payment file. The one place full supplier account numbers leave the hub, so it's audited and never cached.
     *
     * @return array{0: string, 1: string} the CSV and its file name
     */
    public function bankFile(string $batchId): array
    {
        $b = $this->find($batchId);
        $this->purchasing->assert(Permissions::PAY, $b->company_id, 'You can’t pay this company’s suppliers.');
        if (! in_array($b->status, [PaymentBatch::OPEN, PaymentBatch::SENT], true)) {
            throw new ProblemException(409, 'batch-closed', 'This batch is closed', $b->status === PaymentBatch::PAID ? 'This batch is already paid, so there’s nothing to upload.' : 'This batch was deleted.');
        }
        $items = PaymentBatchItem::query()->where('batch_id', $b->id)->where('holds', true)->orderBy('created_at')->get();
        if ($items->isEmpty()) {
            throw new ProblemException(422, 'empty-batch', 'Nothing to pay', 'This batch has no invoices left to pay.');
        }
        $this->assertBankUnchanged(array_values($items->all()));
        $invoices = SupplierInvoice::query()->whereIn('id', $items->pluck('invoice_id'))->get()->keyBy('id');
        $accounts = SupplierBankAccount::query()->whereIn('id', $items->pluck('bank_account_id')->unique()->values())->get()->keyBy('id');
        $company = preg_replace('/[^A-Za-z0-9 ]/', '', $this->organisations->mailBrand($b->company_id)->name) ?? '';
        $lines = [['Beneficiary name', 'Bank', 'Branch code', 'Account number', 'Account type', 'Amount', 'Beneficiary reference', 'Our reference']];
        foreach ($items as $item) {
            $i = $invoices[$item->invoice_id] ?? throw new \LogicException('Invoice missing.');
            $a = $accounts[$item->bank_account_id] ?? throw new \LogicException('Account missing.');
            $number = (string) preg_replace('/[^A-Za-z0-9 \/-]/', '', $i->invoice_number ?? $i->reference);
            $lines[] = [mb_substr($a->account_holder, 0, 60), $a->bank, (string) $a->branch_code, $a->account_number, ucfirst((string) ($a->account_type ?? 'cheque')),
                number_format($item->amount_minor / 100, 2, '.', ''), mb_substr(trim(mb_substr($company, 0, 10).' '.$number), 0, 20), mb_substr($number, 0, 20)];
        }
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new ProblemException(500, 'file', 'Couldn’t make the file', 'Try again in a moment.');
        }
        foreach ($lines as $l) {
            fputcsv($out, array_map(self::safe(...), $l), ',', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        PaymentBatch::query()->whereKey($b->id)->increment('downloads');
        $this->audit->record('purchasing.batch.downloaded', 'payment_batch', $b->id, $b->company_id, ['after' => ['number' => $b->number, 'invoices' => $items->count(), 'total_minor' => $b->total_minor]]);

        return [$csv, 'Bank payments '.$b->number.'.csv'];
    }

    /** @return array<string, mixed> */
    public function markSent(string $batchId): array
    {
        $me = $this->purchasing->userId();
        $b = DB::transaction(function () use ($batchId, $me): PaymentBatch {
            $b = $this->lockOpen($batchId);
            $items = PaymentBatchItem::query()->where('batch_id', $b->id)->where('holds', true)->get();
            if ($items->isEmpty()) {
                throw new ProblemException(422, 'empty-batch', 'Nothing to pay', 'This batch has no invoices in it.');
            }
            $this->assertBankUnchanged(array_values($items->all()));
            $b->forceFill(['status' => PaymentBatch::SENT, 'sent_by' => $me, 'sent_at' => Carbon::now(), 'lock_version' => $b->lock_version + 1])->save();
            $this->audit->record('purchasing.batch.sent', 'payment_batch', $b->id, $b->company_id, ['after' => ['number' => $b->number, 'total_minor' => $b->total_minor]]);

            return $b;
        });

        return $this->show($b->id);
    }

    /**
     * The bank paid the batch: records each payment, tells the books and emails each supplier once.
     * Invoices the bank didn't pay can be left out; they're ready to pay again.
     *
     * @param  list<string>  $notPaid
     * @return array<string, mixed>
     */
    public function markPaid(string $batchId, string $paidOn, ?string $reference, array $notPaid): array
    {
        Payables::assertNotFuture($paidOn);
        $me = $this->purchasing->userId();
        $remit = [];
        $b = DB::transaction(function () use ($batchId, $paidOn, $reference, $notPaid, $me, &$remit): PaymentBatch {
            $b = $this->find($batchId);
            $b = PaymentBatch::query()->whereKey($b->id)->lockForUpdate()->firstOrFail();
            $this->purchasing->assert(Permissions::PAY, $b->company_id, 'You can’t pay this company’s suppliers.');
            if ($b->status !== PaymentBatch::SENT) {
                throw new ProblemException(409, 'not-sent', $b->status === PaymentBatch::PAID ? 'Already paid' : 'Not at the bank yet',
                    $b->status === PaymentBatch::PAID ? 'This batch is already paid, so it can’t be paid again.' : 'Upload the file to your bank and press “Mark sent to bank” first.');
            }
            $items = PaymentBatchItem::query()->where('batch_id', $b->id)->where('holds', true)->orderBy('invoice_id')->get();
            $paidCount = 0;
            foreach ($items as $item) {
                $i = SupplierInvoice::query()->whereKey($item->invoice_id)->lockForUpdate()->firstOrFail();
                if (in_array($item->invoice_id, $notPaid, true)) {
                    $item->forceFill(['holds' => false, 'outcome' => 'left_out'])->save();
                    $i->forceFill(['pay_status' => $i->paid_minor >= $i->total_minor ? SupplierInvoice::PAY_PAID : SupplierInvoice::PAY_READY])->save();

                    continue;
                }
                $amount = min($item->amount_minor, $i->total_minor - $i->paid_minor);
                if ($amount <= 0 || $i->pay_status === SupplierInvoice::PAY_PAID) {
                    continue; // already paid another way (a bank line)
                }
                $this->payables->settle($i, $amount, $paidOn, $reference ?? $b->number, SupplierPayment::BATCH, $b->id, null, $me, false);
                $paidCount++;
                $key = $i->supplier_id ?? $i->id;
                $remit[$key] ??= ['supplier_id' => $i->supplier_id, 'email' => $i->from_email, 'name' => $i->supplier_name, 'items' => []];
                $remit[$key]['items'][] = ['number' => $i->invoice_number, 'amount_minor' => $amount, 'paid_on' => $paidOn];
            }
            $b->refresh();
            $b->forceFill(['status' => $paidCount > 0 || $b->status === PaymentBatch::PAID ? PaymentBatch::PAID : PaymentBatch::CANCELLED, 'paid_on' => $paidOn, 'paid_by' => $me, 'bank_reference' => $reference !== null && trim($reference) !== '' ? mb_substr(trim($reference), 0, 60) : null,
                'lock_version' => $b->lock_version + 1])->save();
            $this->recount($b, true);
            $this->audit->record('purchasing.batch.paid', 'payment_batch', $b->id, $b->company_id, ['after' => ['number' => $b->number, 'paid' => $paidCount, 'left_out' => count($notPaid), 'paid_on' => $paidOn]]);

            return $b;
        });
        $reference = $reference ?? $b->number;
        foreach ($remit as $r) {
            $this->remittances->send($b->company_id, $r['supplier_id'], $r['email'], $r['name'], $r['items'], $reference);
        }

        return $this->show($b->id);
    }

    /** @return array<string, mixed> */
    public static function summary(PaymentBatch $b): array
    {
        return ['id' => $b->id, 'number' => $b->number, 'company_id' => $b->company_id, 'status' => $b->status, 'status_words' => match ($b->status) {
            PaymentBatch::OPEN => 'Not sent yet', PaymentBatch::SENT => 'Sent to the bank', PaymentBatch::PAID => 'Paid', default => 'Deleted',
        }, 'invoice_count' => $b->item_count, 'total_minor' => $b->total_minor, 'currency' => $b->currency, 'downloaded' => $b->downloads > 0,
            'created_at' => $b->created_at->toIso8601String(), 'sent_at' => $b->sent_at?->toIso8601String(), 'paid_on' => $b->paid_on?->toDateString(), 'bank_reference' => $b->bank_reference];
    }

    private function find(string $id): PaymentBatch
    {
        $b = PaymentBatch::query()->whereKey($id)->whereIn('company_id', $this->payables->companies())->first();

        return $b instanceof PaymentBatch ? $b : throw new ProblemException(404, 'not-found', 'Not found', 'That bank batch doesn’t exist, or you can’t see it.');
    }

    private function lockOpen(string $id): PaymentBatch
    {
        $b = PaymentBatch::query()->whereKey($this->find($id)->id)->lockForUpdate()->firstOrFail();
        $this->purchasing->assert(Permissions::PAY, $b->company_id, 'You can’t pay this company’s suppliers.');
        if ($b->status !== PaymentBatch::OPEN) {
            throw new ProblemException(409, 'batch-locked', 'This batch can’t change', match ($b->status) {
                PaymentBatch::SENT => 'This batch is at the bank, so it can’t change. Mark it paid once the bank pays it.',
                PaymentBatch::PAID => 'This batch is already paid.',
                default => 'This batch was deleted.',
            });
        }

        return $b;
    }

    /** Totals from the invoices still in the batch (or, once paid, the ones it paid). */
    private function recount(PaymentBatch $b, bool $paid = false): void
    {
        $q = PaymentBatchItem::query()->where('batch_id', $b->id);
        $paid ? $q->where('outcome', 'paid') : $q->where('holds', true);
        $b->forceFill(['item_count' => (clone $q)->count(), 'total_minor' => (int) (clone $q)->sum('amount_minor')])->save();
    }

    /**
     * @param  array<string, array{verified: SupplierBankAccount|null, pending: bool}>  $status
     */
    private function bankChanged(PaymentBatchItem $item, array $status): ?string
    {
        if (! $item->holds) {
            return null;
        }
        $s = $status[$item->supplier_id] ?? ['verified' => null, 'pending' => false];
        if ($s['pending']) {
            return 'New bank details are waiting to be checked. Take this invoice out, confirm the change on the supplier’s page, then put it in a new batch.';
        }
        if ($s['verified'] === null || $s['verified']->id !== $item->bank_account_id) {
            return 'The bank details changed after this batch was made. Take this invoice out and put it in a new batch.';
        }

        return null;
    }

    /** @param  list<PaymentBatchItem>  $items */
    private function assertBankUnchanged(array $items): void
    {
        $status = $this->bank->payingStatus(array_values(array_unique(array_map(static fn (PaymentBatchItem $i): string => $i->supplier_id, $items))));
        foreach ($items as $item) {
            if (($why = $this->bankChanged($item, $status)) !== null) {
                $name = SupplierInvoice::query()->whereKey($item->invoice_id)->value('supplier_name');
                throw new ProblemException(409, 'bank-change-hold', 'Bank details changed', (is_string($name) ? $name.': ' : '').$why);
            }
        }
    }

    /** Spreadsheet programs run cells that start with = + - @ as formulas; a leading apostrophe stops that. */
    private static function safe(string $v): string
    {
        return preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v;
    }
}
