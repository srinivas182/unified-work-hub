<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Approvals\Contracts\ApprovalRequests;
use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Events\SupplierInvoicePaid;
use App\Modules\Purchasing\Events\SupplierPaymentRemoved;
use App\Modules\Purchasing\Models\PaymentBatch;
use App\Modules\Purchasing\Models\PaymentBatchItem;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Modules\Purchasing\Permissions;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What we owe suppliers and getting it paid (Sprint R3, ADR-0169).
 *
 * A confirmed supplier invoice moves: not started → (waiting for approval) →
 * ready to pay → in a bank batch → paid. Finance marks an invoice ready; if
 * the company set an approval rule for supplier payments that the amount
 * reaches ("Who approves what"), it goes for approval first, and whoever
 * asked can't approve it. A supplier bank change that nobody has checked yet
 * holds payment. The hub never moves money: paid means someone says the bank
 * paid it, or a bank statement line shows it.
 *
 * @phpstan-type Row array<string, mixed>
 */
final readonly class Payables
{
    public const SUBJECT = 'supplier_payment';

    public const CURRENCY = 'ZAR';

    public const BUCKETS = ['current', 'days_1_30', 'days_31_60', 'days_61_90', 'days_90_plus'];

    private const STATE_WORDS = ['new' => 'New', 'waiting' => 'Waiting for approval', 'ready' => 'Ready to pay', 'in_batch' => 'In a bank batch', 'paid' => 'Paid'];

    public function __construct(
        private Access $access,
        private PurchasingAccess $purchasing,
        private ApprovalRequests $approvals,
        private BankDetails $bank,
        private AuditTrail $audit,
        private Organisations $organisations,
        private TenantContextManager $tenancy,
        private Remittances $remittances,
    ) {}

    /** @return list<string> companies where the person can see what's owed to suppliers */
    public function companies(string $permission = Permissions::PAY_VIEW): array
    {
        return array_values(array_filter($this->access->companiesWhere($permission), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    /** The company asked for, or the person's first one; 404 for a company they can't see. */
    public function company(?string $companyId): string
    {
        $mine = $this->companies();
        if ($mine === []) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see what’s owed to suppliers. Ask an admin to let you.');
        }
        if ($companyId === null) {
            return $mine[0];
        }
        if (! in_array($companyId, $mine, true)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That company doesn’t exist, or you can’t see what it owes.');
        }

        return $companyId;
    }

    /**
     * The "To pay" page: confirmed invoices not paid yet (or paid lately), with totals and open bank batches.
     *
     * @return array<string, mixed>
     */
    public function toPay(?string $companyId, ?string $show): array
    {
        $company = $this->company($companyId);
        $today = CarbonImmutable::today();
        $open = $this->confirmed($company)->where(fn ($q) => $q->whereNull('pay_status')->orWhere('pay_status', '!=', SupplierInvoice::PAY_PAID))->orderByRaw('COALESCE(due_date, invoice_date + 30)')->limit(500)->get();
        $rows = $this->present(array_values($open->all()));
        $paid = $show === 'paid'
            ? $this->present(array_values($this->confirmed($company)->where('pay_status', SupplierInvoice::PAY_PAID)->where('paid_on', '>=', $today->subDays(90)->toDateString())->orderByDesc('paid_on')->limit(200)->get()->all()))
            : [];

        $totals = ['owed_minor' => 0, 'overdue_minor' => 0, 'overdue_count' => 0, 'due_week_minor' => 0, 'due_week_count' => 0, 'ready_minor' => 0, 'on_hold_count' => 0];
        $counts = array_fill_keys(array_keys(self::STATE_WORDS), 0);
        foreach ($rows as $r) {
            $owed = (int) $r['owed_minor'];
            $totals['owed_minor'] += $owed;
            $counts[(string) $r['state']]++;
            if ($r['overdue'] === true) {
                $totals['overdue_minor'] += $owed;
                $totals['overdue_count']++;
            } elseif ($r['due_in_days'] !== null && $r['due_in_days'] <= 6) {
                $totals['due_week_minor'] += $owed;
                $totals['due_week_count']++;
            }
            if ($r['state'] === 'ready') {
                $totals['ready_minor'] += $owed;
            }
            if ($r['on_hold'] === true) {
                $totals['on_hold_count']++;
            }
        }
        $counts['paid'] = $this->confirmed($company)->where('pay_status', SupplierInvoice::PAY_PAID)->where('paid_on', '>=', $today->subDays(90)->toDateString())->count();
        $batches = PaymentBatch::query()->where('company_id', $company)->whereIn('status', [PaymentBatch::OPEN, PaymentBatch::SENT])->orderBy('created_at')->get();

        return [
            'company_id' => $company,
            'currency' => self::CURRENCY,
            'totals' => $totals,
            'counts' => $counts,
            'invoices' => $rows,
            'paid' => $paid,
            'batches' => array_values($batches->map(fn (PaymentBatch $b): array => PaymentBatches::summary($b))->all()),
            'has_approval_rule' => $this->approvals->hasRuleFor($company, self::SUBJECT, PHP_INT_MAX),
            'can_manage' => $this->purchasing->can(Permissions::PAY, $company),
            'companies' => $this->companyChoices(),
        ];
    }

    /**
     * What we owe each supplier, by how late it is (by due date).
     *
     * @return array{company_id: string, currency: string, as_at: string, buckets: array<string, int>, total_minor: int, suppliers: list<array{supplier_id: string|null, name: string, total_minor: int, buckets: array<string, int>, invoices: int, oldest_days_late: int}>, companies: list<array{id: string, name: string}>}
     */
    public function owedBySupplier(?string $companyId): array
    {
        $company = $this->company($companyId);
        $today = CarbonImmutable::today();
        $buckets = array_fill_keys(self::BUCKETS, 0);
        $rows = [];
        $open = $this->confirmed($company)->where(fn ($q) => $q->whereNull('pay_status')->orWhere('pay_status', '!=', SupplierInvoice::PAY_PAID))->get();
        foreach ($open as $i) {
            $owed = $i->total_minor - $i->paid_minor;
            if ($owed <= 0) {
                continue;
            }
            $late = (int) self::due($i)->diffInDays($today, false);
            $bucket = self::bucket($late);
            $key = $i->supplier_id ?? 'none:'.($i->supplier_name ?? '');
            $rows[$key] ??= ['supplier_id' => $i->supplier_id, 'name' => $i->supplier_name ?? 'No supplier name', 'total_minor' => 0, 'buckets' => array_fill_keys(self::BUCKETS, 0), 'invoices' => 0, 'oldest_days_late' => 0];
            $rows[$key]['total_minor'] += $owed;
            $rows[$key]['buckets'][$bucket] += $owed;
            $rows[$key]['invoices']++;
            $rows[$key]['oldest_days_late'] = max($rows[$key]['oldest_days_late'], max(0, $late));
            $buckets[$bucket] += $owed;
        }
        $rows = array_values($rows);
        usort($rows, static fn (array $a, array $b): int => [$b['oldest_days_late'] > 0, $b['total_minor']] <=> [$a['oldest_days_late'] > 0, $a['total_minor']]);

        return ['company_id' => $company, 'currency' => self::CURRENCY, 'as_at' => $today->toDateString(), 'buckets' => $buckets, 'total_minor' => array_sum($buckets),
            'suppliers' => $rows, 'companies' => $this->companyChoices()];
    }

    /**
     * What we owe one supplier, in each company the person can see; null when they can't see what's owed.
     *
     * @return array{owed_minor: int, overdue_minor: int, invoices: int, currency: string, companies: list<array{company_id: string, company: string, owed_minor: int, overdue_minor: int}>}|null
     */
    public function supplierBalance(string $supplierId): ?array
    {
        $mine = $this->companies();
        if ($mine === []) {
            return null;
        }
        $names = $this->organisations->companyNames();
        $today = CarbonImmutable::today();
        $by = [];
        $count = 0;
        foreach (SupplierInvoice::query()->where('supplier_id', $supplierId)->where('status', SupplierInvoice::CONFIRMED)->whereIn('company_id', $mine)
            ->where(fn ($q) => $q->whereNull('pay_status')->orWhere('pay_status', '!=', SupplierInvoice::PAY_PAID))->get() as $i) {
            $owed = $i->total_minor - $i->paid_minor;
            $c = (string) $i->company_id;
            $by[$c] ??= ['company_id' => $c, 'company' => $names[$c] ?? 'Company', 'owed_minor' => 0, 'overdue_minor' => 0];
            $by[$c]['owed_minor'] += $owed;
            $by[$c]['overdue_minor'] += self::due($i)->lt($today) ? $owed : 0;
            $count++;
        }
        $by = array_values($by);

        return ['owed_minor' => array_sum(array_column($by, 'owed_minor')), 'overdue_minor' => array_sum(array_column($by, 'overdue_minor')), 'invoices' => $count,
            'currency' => self::CURRENCY, 'companies' => $by];
    }

    /**
     * Marks invoices ready to pay; ones over the approval limit go for approval first.
     *
     * @param  list<string>  $invoiceIds
     * @return array{ready: int, waiting: int, skipped: list<array{id: string, why: string}>, words: string}
     */
    public function markReady(array $invoiceIds): array
    {
        $me = $this->purchasing->userId();
        $ready = $waiting = 0;
        $skipped = [];
        foreach (array_values(array_unique($invoiceIds)) as $id) {
            try {
                $done = DB::transaction(function () use ($id, $me): string {
                    $i = $this->lockForPaying($id, Permissions::PAY);
                    if ($i->pay_status !== null) {
                        throw new ProblemException(409, 'already-moving', 'Already on its way', 'This invoice is already '.mb_strtolower(self::STATE_WORDS[self::state($i)]).'.');
                    }
                    $this->assertNotCopy($i);
                    $owed = $i->total_minor - $i->paid_minor;
                    $company = (string) $i->company_id;
                    if ($this->approvals->hasRuleFor($company, self::SUBJECT, $owed)) {
                        $due = self::due($i)->format('j M Y');
                        $requestId = $this->approvals->askFor($company, self::SUBJECT, 'Pay '.($i->supplier_name ?? 'a supplier').' '.self::rand($owed),
                            $owed, mb_substr('Invoice '.($i->invoice_number ?? $i->reference).' from '.($i->supplier_name ?? 'a supplier').", due {$due}", 0, 1000), null, $me, self::SUBJECT, $i->id);
                        $i->forceFill(['pay_status' => SupplierInvoice::PAY_WAITING, 'pay_approval_id' => $requestId, 'ready_by' => $me, 'ready_at' => Carbon::now(), 'pay_note' => null])->save();
                        $this->audit->record('purchasing.payment.approval_asked', 'supplier_invoice', $i->id, $company, ['after' => ['amount_minor' => $owed]]);

                        return 'waiting';
                    }
                    $i->forceFill(['pay_status' => SupplierInvoice::PAY_READY, 'ready_by' => $me, 'ready_at' => Carbon::now(), 'pay_note' => null])->save();
                    $this->audit->record('purchasing.payment.ready', 'supplier_invoice', $i->id, $company, ['after' => ['amount_minor' => $owed]]);

                    return 'ready';
                });
                $done === 'ready' ? $ready++ : $waiting++;
            } catch (ProblemException $e) {
                if (count($invoiceIds) === 1) {
                    throw $e;
                }
                $skipped[] = ['id' => $id, 'why' => $e->detail];
            }
        }
        $words = implode(', ', array_filter([
            $ready > 0 ? "{$ready} ready to pay" : null,
            $waiting > 0 ? "{$waiting} sent for approval" : null,
            $skipped !== [] ? count($skipped).' left as they were' : null,
        ]));

        return ['ready' => $ready, 'waiting' => $waiting, 'skipped' => $skipped, 'words' => $words === '' ? 'Nothing changed.' : ucfirst($words).'.'];
    }

    /** An approval for paying an invoice was decided (listener). Whoever asked can never be the one who approved. */
    public function decided(ApprovalDecided $event): void
    {
        if ($event->sourceModule !== self::SUBJECT || $event->subjectType !== self::SUBJECT || $event->sourceId === null) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($event->groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($event->groupId, $companies), function () use ($event): void {
            DB::transaction(function () use ($event): void {
                $i = SupplierInvoice::query()->whereKey($event->sourceId)->lockForUpdate()->first();
                if (! $i instanceof SupplierInvoice || $i->pay_approval_id !== $event->requestId || $i->pay_status !== SupplierInvoice::PAY_WAITING) {
                    return;
                }
                $selfApproved = $event->status === 'approved' && $i->ready_by !== null && $this->approvals->isApprover($event->requestId, $i->ready_by);
                if ($event->status === 'approved' && ! $selfApproved) {
                    $i->forceFill(['pay_status' => SupplierInvoice::PAY_READY])->save();
                } else {
                    $comment = $event->status === 'rejected' ? $this->approvals->lastComment($event->requestId) : null;
                    $note = match (true) {
                        $selfApproved => 'Only you could approve this, and nobody approves their own payment. Add another approver in Who approves what.',
                        $event->status === 'rejected' => 'Turned down'.($comment !== null ? ': '.$comment : '.'),
                        default => 'The approval was cancelled.',
                    };
                    $i->forceFill(['pay_status' => null, 'pay_approval_id' => null, 'pay_note' => mb_substr($note, 0, 300)])->save();
                }
                $this->audit->record('purchasing.payment.approval_decided', 'supplier_invoice', $i->id, $i->company_id, ['after' => ['status' => $selfApproved ? 'refused_own' : $event->status]]);
            });
        });
    }

    /**
     * Someone paid the invoice outside a batch and says so: the date and the bank's reference.
     *
     * @return Row
     */
    public function payByHand(string $invoiceId, string $paidOn, ?string $reference): array
    {
        self::assertNotFuture($paidOn);
        $me = $this->purchasing->userId();
        $paid = DB::transaction(function () use ($invoiceId, $paidOn, $reference, $me): SupplierInvoice {
            $i = $this->lockForPaying($invoiceId, Permissions::PAY);
            match ($i->pay_status) {
                SupplierInvoice::PAY_PAID => throw new ProblemException(409, 'already-paid', 'Already paid', 'This invoice is already paid, so it can’t be paid again.'),
                SupplierInvoice::PAY_IN_BATCH => throw new ProblemException(409, 'in-batch', 'It’s in a bank batch', 'This invoice is in a bank batch. Mark the batch paid, or take it out of the batch first.'),
                SupplierInvoice::PAY_WAITING => throw new ProblemException(403, 'needs-approval', 'Waiting for approval', 'This payment is waiting for approval. Once it’s approved you can mark it paid.'),
                default => null,
            };
            $owed = $i->total_minor - $i->paid_minor;
            if ($i->pay_status === null && $this->approvals->hasRuleFor((string) $i->company_id, self::SUBJECT, $owed)) {
                throw new ProblemException(403, 'needs-approval', 'Needs approval first', 'Payments this big need approval. Press “Mark ready to pay” to send it for approval first.');
            }
            $this->assertNoHold($i);
            $this->assertNotCopy($i);
            $this->settle($i, $owed, $paidOn, $reference, SupplierPayment::HAND, null, null, $me, true);
            $this->audit->record('purchasing.payment.paid', 'supplier_invoice', $i->id, $i->company_id, ['after' => ['amount_minor' => $owed, 'paid_on' => $paidOn, 'reference' => $reference]]);

            return $i;
        });

        return $this->present([$paid])[0];
    }

    /**
     * Takes back payments marked by hand or from a batch (a mistake, or the bank sent it back). Bank-line payments are undone in the books.
     *
     * @return Row
     */
    public function undo(string $invoiceId): array
    {
        $me = $this->purchasing->userId();
        $removed = [];
        $i = DB::transaction(function () use ($invoiceId, $me, &$removed): SupplierInvoice {
            $i = $this->lockForPaying($invoiceId, Permissions::PAY);
            $payments = SupplierPayment::query()->where('invoice_id', $i->id)->whereNull('removed_at')->where('source', '!=', SupplierPayment::BANK)->get();
            if ($payments->isEmpty()) {
                throw new ProblemException(409, 'nothing-to-undo', 'Nothing to undo', SupplierPayment::query()->where('invoice_id', $i->id)->whereNull('removed_at')->exists()
                    ? 'This payment came from a bank statement line. Undo the match in Accounting → Bank instead.' : 'No payment was marked on this invoice.');
            }
            foreach ($payments as $p) {
                $p->forceFill(['removed_at' => Carbon::now(), 'removed_by' => $me])->save();
                $i->paid_minor -= $p->amount_minor;
                if ($p->batch_id !== null) {
                    PaymentBatchItem::query()->where('batch_id', $p->batch_id)->where('invoice_id', $i->id)->update(['outcome' => 'undone']);
                }
                $removed[] = $p->id;
            }
            $i->forceFill(['pay_status' => $i->paid_minor >= $i->total_minor ? SupplierInvoice::PAY_PAID : SupplierInvoice::PAY_READY,
                'paid_on' => $i->paid_minor > 0 ? $i->paid_on : null])->save();
            $this->audit->record('purchasing.payment.undone', 'supplier_invoice', $i->id, $i->company_id, ['after' => ['payments' => count($removed)]]);
            foreach ($removed as $paymentId) {
                event(new SupplierPaymentRemoved($i->group_id, (string) $i->company_id, $paymentId, $i->id));
            }

            return $i;
        });

        return $this->present([$i])[0];
    }

    /**
     * Records money paid against a locked invoice. Call inside a transaction, with the invoice locked.
     * Marks it paid once nothing is owed, releases it from its batch, tells the books and (when asked) the supplier.
     */
    public function settle(SupplierInvoice $i, int $amount, string $paidOn, ?string $reference, string $source, ?string $batchId, ?string $bankLineId, ?string $userId, bool $remit): SupplierPayment
    {
        $payment = SupplierPayment::query()->create([
            'company_id' => $i->company_id, 'invoice_id' => $i->id, 'supplier_id' => $i->supplier_id, 'batch_id' => $batchId, 'amount_minor' => $amount, 'currency' => self::CURRENCY,
            'paid_on' => $paidOn, 'reference' => $reference !== null && trim($reference) !== '' ? mb_substr(trim($reference), 0, 60) : null, 'source' => $source,
            'bank_line_id' => $bankLineId, 'recorded_by' => $userId, 'created_at' => Carbon::now(),
        ]);
        $waitingFor = $i->pay_status === SupplierInvoice::PAY_WAITING ? $i->pay_approval_id : null;
        $i->paid_minor += $amount;
        $fully = $i->paid_minor >= $i->total_minor;
        if ($fully && $waitingFor !== null) {
            $this->approvals->withdraw($waitingFor); // paid already (a bank line): nothing left to approve
        }
        $i->forceFill(['paid_on' => $paidOn, 'pay_status' => $fully ? SupplierInvoice::PAY_PAID : $i->pay_status])->save();
        if ($fully) {
            $this->releaseFromBatch($i, $paidOn, $userId);
        }
        event(new SupplierInvoicePaid($i->group_id, (string) $i->company_id, $payment->id, $i->id, $i->supplier_id, $i->supplier_name, $i->invoice_number,
            $amount, self::CURRENCY, $paidOn, $payment->reference, $source));
        if ($remit && $fully) {
            $company = (string) $i->company_id;
            $items = [['number' => $i->invoice_number, 'amount_minor' => $i->total_minor, 'paid_on' => $paidOn]];
            DB::afterCommit(fn () => $this->remittances->send($company, $i->supplier_id, $i->from_email, $i->supplier_name, $items, $payment->reference));
        }

        return $payment;
    }

    /** A confirmed invoice in a company where the person has this permission, locked; 404 when they can't see it, 403 when they can't act. */
    public function lockForPaying(string $invoiceId, string $permission): SupplierInvoice
    {
        $i = SupplierInvoice::query()->whereKey($invoiceId)->where('status', SupplierInvoice::CONFIRMED)->whereIn('company_id', $this->companies())->lockForUpdate()->first();
        if (! $i instanceof SupplierInvoice) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That supplier invoice doesn’t exist, isn’t confirmed yet, or you can’t see it.');
        }
        $this->purchasing->assert($permission, (string) $i->company_id, 'You can’t pay this company’s suppliers. Ask an admin to let you.');

        return $i;
    }

    /** Payment is held while a supplier's bank change waits to be checked. */
    public function assertNoHold(SupplierInvoice $i): void
    {
        if ($i->supplier_id !== null && $this->bank->hasPendingChange($i->supplier_id)) {
            throw new ProblemException(409, 'bank-change-hold', 'On hold: bank details changed', ($i->supplier_name ?? 'This supplier').'’s new bank details haven’t been checked yet. Someone must phone them on the number on file and confirm the change on the supplier’s page first.');
        }
    }

    /** A copy of an invoice confirmed twice before that was blocked can't be paid (Sprint R3). */
    public function assertNotCopy(SupplierInvoice $i): void
    {
        if ($i->duplicate_of === null) {
            return;
        }
        $first = SupplierInvoice::query()->find($i->duplicate_of);
        throw new ProblemException(409, 'duplicate', 'Already in the hub', ($first instanceof SupplierInvoice ? InvoiceChecks::alreadyInTheHub($first) : 'This invoice is already in the hub.')
            .' Pay the first one; ask support to remove this copy.');
    }

    /**
     * @param  list<SupplierInvoice>  $invoices
     * @return list<Row>
     */
    public function present(array $invoices): array
    {
        $today = CarbonImmutable::today();
        $bank = $this->bank->payingStatus(array_values(array_unique(array_filter(array_map(static fn (SupplierInvoice $i): ?string => $i->supplier_id, $invoices)))));
        $items = PaymentBatchItem::query()->whereIn('invoice_id', array_map(static fn (SupplierInvoice $i): string => $i->id, $invoices))->where('holds', true)->get()->keyBy('invoice_id');
        $batches = PaymentBatch::query()->whereIn('id', $items->pluck('batch_id')->unique()->values())->get()->keyBy('id');
        $firsts = SupplierInvoice::query()->whereIn('id', array_values(array_filter(array_map(static fn (SupplierInvoice $i): ?string => $i->duplicate_of, $invoices))))->pluck('reference', 'id');
        $out = [];
        foreach ($invoices as $i) {
            $due = self::due($i);
            $owed = $i->total_minor - $i->paid_minor;
            $late = (int) $due->diffInDays($today, false);
            $state = self::state($i);
            $status = $i->supplier_id !== null ? ($bank[$i->supplier_id] ?? null) : null;
            $onHold = $state !== 'paid' && ($status['pending'] ?? false);
            $item = $items[$i->id] ?? null;
            $batch = $item instanceof PaymentBatchItem ? ($batches[$item->batch_id] ?? null) : null;
            $out[] = [
                'id' => $i->id, 'reference' => $i->reference, 'company_id' => $i->company_id,
                'supplier' => ['id' => $i->supplier_id, 'name' => $i->supplier_name ?? 'No supplier name'],
                'invoice_number' => $i->invoice_number, 'invoice_date' => $i->invoice_date?->toDateString(), 'due_date' => $due->toDateString(), 'due_date_given' => $i->due_date !== null,
                'total_minor' => $i->total_minor, 'paid_minor' => $i->paid_minor, 'owed_minor' => max(0, $owed), 'currency' => self::CURRENCY,
                'state' => $state, 'state_words' => self::STATE_WORDS[$state],
                'overdue' => $state !== 'paid' && $late > 0, 'days_late' => max(0, $late), 'due_in_days' => $late <= 0 ? -$late : null,
                'on_hold' => $onHold, 'hold_words' => $onHold ? 'New bank details waiting to be checked' : null,
                'has_bank_details' => ($status['verified'] ?? null) !== null,
                'needs_approval' => $state === 'new' && $owed > 0 && $this->approvals->hasRuleFor((string) $i->company_id, self::SUBJECT, $owed),
                'note' => $i->pay_note,
                'copy_of' => $i->duplicate_of !== null ? ($firsts[$i->duplicate_of] ?? 'another invoice') : null,
                'batch' => $batch instanceof PaymentBatch ? ['id' => $batch->id, 'number' => $batch->number, 'status' => $batch->status] : null,
                'paid_on' => $i->paid_on?->toDateString(),
            ];
        }

        return $out;
    }

    public static function state(SupplierInvoice $i): string
    {
        return $i->pay_status ?? 'new';
    }

    /** When it's due: the date on the invoice, else 30 days after it was issued. */
    public static function due(SupplierInvoice $i): CarbonImmutable
    {
        if ($i->due_date !== null) {
            return CarbonImmutable::parse($i->due_date->toDateString());
        }

        return CarbonImmutable::parse(($i->invoice_date ?? $i->created_at)->toDateString())->addDays(30);
    }

    public static function bucket(int $daysLate): string
    {
        return $daysLate <= 0 ? 'current' : ($daysLate <= 30 ? 'days_1_30' : ($daysLate <= 60 ? 'days_31_60' : ($daysLate <= 90 ? 'days_61_90' : 'days_90_plus')));
    }

    public static function rand(int $minor): string
    {
        return Remittances::rand($minor);
    }

    public static function assertNotFuture(string $date): void
    {
        if ($date > CarbonImmutable::today()->toDateString()) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'The date paid can’t be in the future. Mark it paid once the bank has paid it.',
                ['errors' => ['paid_on' => ['The date paid can’t be in the future.']]]);
        }
    }

    /** @return list<array{id: string, name: string}> */
    public function companyChoices(): array
    {
        $names = $this->organisations->companyNames();

        return array_values(array_map(static fn (string $c): array => ['id' => $c, 'name' => $names[$c] ?? 'Company'], $this->companies()));
    }

    /** @return Builder<SupplierInvoice> */
    private function confirmed(string $companyId): Builder
    {
        return SupplierInvoice::query()->where('company_id', $companyId)->where('status', SupplierInvoice::CONFIRMED);
    }

    /** A fully paid invoice leaves its batch; a sent batch with nothing left to pay is paid. */
    private function releaseFromBatch(SupplierInvoice $i, string $paidOn, ?string $userId): void
    {
        $item = PaymentBatchItem::query()->where('invoice_id', $i->id)->where('holds', true)->first();
        if (! $item instanceof PaymentBatchItem) {
            return;
        }
        $item->forceFill(['holds' => false, 'outcome' => 'paid'])->save();
        $batch = PaymentBatch::query()->whereKey($item->batch_id)->lockForUpdate()->first();
        if ($batch instanceof PaymentBatch && $batch->status !== PaymentBatch::PAID && ! PaymentBatchItem::query()->where('batch_id', $batch->id)->where('holds', true)->exists()) {
            $batch->forceFill(['status' => PaymentBatch::PAID, 'paid_on' => $paidOn, 'paid_by' => $userId, 'lock_version' => $batch->lock_version + 1])->save();
        }
    }
}
