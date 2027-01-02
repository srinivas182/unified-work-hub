<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Book;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\Mapping;
use App\Modules\Accounting\Models\PostingIssue;
use App\Modules\Billing\Contracts\SalesDocuments;
use App\Modules\Purchasing\Contracts\PurchaseDocuments;
use App\Modules\Purchasing\Contracts\SupplierPayments;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

/**
 * Invoices, credit notes, payments and supplier invoices post to the books by
 * themselves (Sprint 32C, ADR-0088).
 *
 * - Posting never stops the work it comes from: anything that can't post is
 *   written down as an issue the books page shows, with Try again.
 * - Posting is idempotent: the same document posts once.
 * - A document dated in a closed month posts on the first open day, saying so.
 * - Documents dated before the books start are left to opening balances.
 */
final readonly class AutoPosting
{
    public const PAYMENT_METHODS = ['eft', 'card', 'paystack', 'payfast', 'yoco', 'ozow', 'peach', 'ikhokha', 'netcash', 'stripe', 'paypal', 'cash', 'other'];

    public function __construct(
        private Books $books,
        private Ledger $ledger,
        private Accounts $accounts,
        private SalesDocuments $sales,
        private PurchaseDocuments $purchases,
        private SupplierPayments $supplierPayments,
    ) {}

    public function invoice(string $companyId, string $invoiceId): void
    {
        $this->attempt($companyId, 'invoice', $invoiceId, function (Book $book) use ($companyId, $invoiceId): ?string {
            $doc = $this->sales->document($invoiceId) ?? throw new ProblemException(404, 'gone', 'Not found', 'The invoice isn’t issued any more.');
            $credit = $doc['kind'] === 'credit_note';
            $income = [];
            foreach ($doc['lines'] as $l) {
                $account = $this->mapped($companyId, 'item', $l['item_id'], 'sales');
                $income[$account] = ($income[$account] ?? 0) + $l['net_minor'];
            }
            $lines = [$this->line($this->accounts->system($companyId, 'debtors')->id, $doc['total_minor'], ($credit ? 'Credit note ' : 'Invoice ').$doc['number'], 'client', $doc['client_id'])];
            foreach ($income as $account => $net) {
                $lines[] = $this->line($account, -$net);
            }
            $lines[] = $this->line($this->accounts->system($companyId, 'vat_output')->id, -$doc['vat_minor'], null, null, null, 'output');
            $lines[] = $this->line($this->accounts->system($companyId, 'rounding')->id, -($doc['total_minor'] - array_sum($income) - $doc['vat_minor']));
            $memo = ($credit ? 'Credit note ' : 'Invoice ').$doc['number'].($doc['client'] !== null ? ' · '.$doc['client'] : '');

            return $this->post($book, $doc['issued_on'], $credit ? 'credit_note' : 'invoice', $memo, $lines, 'invoice', $invoiceId);
        }, fn () => $this->labelFor('invoice', $invoiceId));
    }

    public function payment(string $companyId, string $paymentId, int $amount, string $method, string $receivedOn, ?string $invoiceNumber, ?string $clientId): void
    {
        $this->attempt($companyId, 'payment', $paymentId, function (Book $book) use ($companyId, $paymentId, $amount, $method, $receivedOn, $invoiceNumber, $clientId): ?string {
            $bank = $this->mapped($companyId, 'payment_method', $method, 'bank');
            $memo = 'Payment'.($invoiceNumber !== null ? ' for '.$invoiceNumber : '').' · '.self::methodLabel($method);
            $lines = [$this->line($bank, $amount), $this->line($this->accounts->system($companyId, 'debtors')->id, -$amount, null, 'client', $clientId)];

            return $this->post($book, $receivedOn, 'payment', $memo, $lines, 'payment', $paymentId);
        }, fn () => 'Payment of R '.number_format($amount / 100, 2, '.', ' '));
    }

    public function paymentRemoved(string $companyId, string $paymentId): void
    {
        $entry = Entry::query()->where('company_id', $companyId)->where('kind', 'payment')->where('source_type', 'payment')->where('source_id', $paymentId)->whereNull('reversed_by_id')->first();
        if ($entry !== null) {
            $this->ledger->reverse($entry, 'the payment was removed', null);
        }
        PostingIssue::query()->where('company_id', $companyId)->where('source_type', 'payment')->where('source_id', $paymentId)->whereNull('resolved_at')->update(['resolved_at' => now()]);
    }

    /** @param  array{supplier_id: string|null, supplier: string|null, invoice_number: string|null, invoice_date: string, net_minor: int, vat_minor: int, total_minor: int}  $doc */
    public function supplierInvoice(string $companyId, string $invoiceId, array $doc): void
    {
        $this->attempt($companyId, 'supplier_invoice', $invoiceId, function (Book $book) use ($companyId, $invoiceId, $doc): ?string {
            $cost = $this->mapped($companyId, 'supplier', $doc['supplier_id'], 'purchases');
            $lines = [
                $this->line($cost, $doc['net_minor'], $doc['invoice_number'] !== null ? 'Invoice '.$doc['invoice_number'] : null),
                $this->line($this->accounts->system($companyId, 'vat_input')->id, $doc['vat_minor'], null, null, null, 'input'),
                $this->line($this->accounts->system($companyId, 'creditors')->id, -$doc['total_minor'], null, 'supplier', $doc['supplier_id']),
                $this->line($this->accounts->system($companyId, 'rounding')->id, $doc['total_minor'] - $doc['net_minor'] - $doc['vat_minor']),
            ];
            $memo = 'Supplier invoice'.($doc['invoice_number'] !== null ? ' '.$doc['invoice_number'] : '').($doc['supplier'] !== null ? ' · '.$doc['supplier'] : '');

            return $this->post($book, $doc['invoice_date'], 'supplier_invoice', $memo, $lines, 'supplier_invoice', $invoiceId);
        }, fn () => 'Supplier invoice'.($doc['invoice_number'] !== null ? ' '.$doc['invoice_number'] : '').($doc['supplier'] !== null ? ' from '.$doc['supplier'] : ''));
    }

    /**
     * A supplier paid by hand or from a bank batch (Sprint R3, ADR-0169): what we owe the supplier
     * goes down, and so does the bank. Payments from bank lines are posted when the line is matched.
     */
    public function supplierPayment(string $companyId, string $paymentId, ?string $supplierId, ?string $supplier, ?string $invoiceNumber, int $amountMinor, string $paidOn): void
    {
        $what = 'Paid '.($supplier ?? 'supplier').($invoiceNumber !== null ? ' invoice '.$invoiceNumber : '');
        $this->attempt($companyId, 'supplier_payment', $paymentId, function (Book $book) use ($companyId, $paymentId, $supplierId, $amountMinor, $paidOn, $what): ?string {
            $lines = [
                $this->line($this->accounts->system($companyId, 'creditors')->id, $amountMinor, null, 'supplier', $supplierId),
                $this->line($this->accounts->system($companyId, 'bank')->id, -$amountMinor),
            ];

            return $this->post($book, $paidOn, 'supplier_payment', $what, $lines, 'supplier_payment', $paymentId);
        }, fn () => $what);
    }

    /** A supplier payment was taken back (Sprint R3): its entry is reversed. */
    public function supplierPaymentRemoved(string $companyId, string $paymentId): void
    {
        $entry = Entry::query()->where('company_id', $companyId)->where('kind', 'supplier_payment')->where('source_type', 'supplier_payment')->where('source_id', $paymentId)->whereNull('reversed_by_id')->first();
        if ($entry !== null) {
            $this->ledger->reverse($entry, 'the supplier payment was taken back', null);
        }
        PostingIssue::query()->where('company_id', $companyId)->where('source_type', 'supplier_payment')->where('source_id', $paymentId)->whereNull('resolved_at')->update(['resolved_at' => now()]);
    }

    /**
     * A finalised pay run (Sprint 37C, ADR-0104). Salaries carry the whole
     * cost (gross, the company's contributions, its UIF and SDL); what's
     * held for SARS, for the funds and for staff waits in its own account
     * until it's paid.
     *
     * @param  array{label: string, pay_date: string, gross: int, paye: int, uif_employee: int, uif_employer: int, sdl: int, deductions: int, employer: int, net: int}  $run
     */
    public function payRun(string $companyId, string $runId, array $run): void
    {
        $this->attempt($companyId, 'pay_run', $runId, function (Book $book) use ($companyId, $runId, $run): ?string {
            $cost = $run['gross'] + $run['employer'] + $run['uif_employer'] + $run['sdl'];
            $lines = [
                $this->line($this->accounts->system($companyId, 'salaries')->id, $cost, 'Gross pay and the company’s contributions'),
                $this->line($this->accounts->system($companyId, 'payroll_taxes')->id, -($run['paye'] + $run['uif_employee'] + $run['uif_employer'] + $run['sdl']), 'PAYE, UIF and SDL for SARS'),
                $this->line($this->accounts->payrollDeductions($companyId)->id, -($run['deductions'] + $run['employer']), 'Owed to funds'),
                $this->line($this->accounts->system($companyId, 'salaries_payable')->id, -$run['net'], 'Net pay owed to staff'),
            ];

            return $this->post($book, $run['pay_date'], 'payroll', 'Pay run · '.$run['label'], $lines, 'pay_run', $runId);
        }, fn () => 'Pay run '.$run['label']);
    }

    /**
     * A pay run was undone (Batch C, ADR-0171): the entry it posted is reversed (on its date
     * if that month is open, else today). Finalising it again posts under a new source id.
     */
    public function payRunUndone(string $companyId, string $postingRef, string $reason): void
    {
        $entry = Entry::query()->where('company_id', $companyId)->where('kind', 'payroll')->where('source_type', 'pay_run')->where('source_id', $postingRef)->whereNull('reversed_by_id')->first();
        if ($entry !== null) {
            $this->ledger->reverse($entry, 'the pay run was undone ('.mb_substr($reason, 0, 120).')', null);
        }
        PostingIssue::query()->where('company_id', $companyId)->where('source_type', 'pay_run')->where('source_id', $postingRef)->whereNull('resolved_at')->update(['resolved_at' => now()]);
    }

    /**
     * An approved expense claim (Sprint 43C, ADR-0123): the cost goes to the
     * category's account (or the one set for it), claimable VAT to VAT paid,
     * and what's owed to the person to "Expense claims owed to staff".
     */
    public function expenseClaim(string $companyId, string $claimId, string $spentOn, string $category, int $totalMinor, int $vatMinor, string $memo, string $accountCode): void
    {
        $this->attempt($companyId, 'expense_claim', $claimId, function (Book $book) use ($companyId, $claimId, $spentOn, $category, $totalMinor, $vatMinor, $memo, $accountCode): ?string {
            $lines = [
                $this->line($this->expenseAccount($companyId, $category, $accountCode), $totalMinor - $vatMinor, $memo),
                $this->line($this->accounts->system($companyId, 'vat_input')->id, $vatMinor, null, null, null, 'input'),
                $this->line($this->accounts->staffClaims($companyId)->id, -$totalMinor, 'Owed to the person who paid'),
            ];

            return $this->post($book, $spentOn, 'expense', $memo, $lines, 'expense_claim', $claimId);
        }, fn () => $memo);
    }

    /** An expense claim paid back to the person (Sprint 43C): from the bank, clearing what was owed. */
    public function expensePaid(string $companyId, string $claimId, string $paidOn, int $totalMinor, string $memo): void
    {
        $this->attempt($companyId, 'expense_paid', $claimId, function (Book $book) use ($companyId, $claimId, $paidOn, $totalMinor, $memo): ?string {
            $lines = [
                $this->line($this->accounts->staffClaims($companyId)->id, $totalMinor, 'Paid back'),
                $this->line($this->accounts->system($companyId, 'bank')->id, -$totalMinor, null),
            ];

            return $this->post($book, $paidOn, 'expense_paid', 'Paid back · '.$memo, $lines, 'expense_claim', $claimId);
        }, fn () => 'Paying back '.$memo);
    }

    /** The account for an expense category: the one set for it, else the chart's usual account, else cost of sales. */
    private function expenseAccount(string $companyId, string $category, string $code): string
    {
        $set = Mapping::query()->where('company_id', $companyId)->where('kind', 'expense')->where('ref', $category)->value('account_id');
        if (is_string($set) && Account::query()->whereKey($set)->whereNull('archived_at')->exists()) {
            return $set;
        }
        $byCode = Account::query()->where('company_id', $companyId)->where('code', $code)->whereNull('archived_at')->where('type', 'expense')->value('id');

        return is_string($byCode) ? $byCode : $this->accounts->system($companyId, 'purchases')->id;
    }

    /**
     * Post everything since the books started that isn't posted yet: run when
     * the books are set up, and from "Post what’s missing".
     *
     * @return array{posted: int, issues: int}
     */
    public function catchUp(string $companyId): array
    {
        $book = $this->books->get($companyId);
        $from = $book->starts_on->toDateString();
        $before = Entry::query()->where('company_id', $companyId)->whereNotNull('source_id')->count();
        foreach ($this->sales->issuedSince($companyId, $from) as $id) {
            $this->invoice($companyId, $id);
        }
        foreach ($this->sales->paymentsSince($companyId, $from) as $p) {
            $this->payment($companyId, $p['id'], $p['amount_minor'], $p['method'], $p['received_on'], $p['invoice_number'], $p['client_id']);
        }
        foreach ($this->purchases->confirmedSince($companyId, $from) as $s) {
            $this->supplierInvoice($companyId, $s['id'], $s);
        }
        foreach ($this->supplierPayments->paymentsSince($companyId, $from) as $p) {
            $this->supplierPayment($companyId, $p['id'], $p['supplier_id'], $p['supplier'], $p['invoice_number'], $p['amount_minor'], $p['paid_on']);
        }

        return [
            'posted' => Entry::query()->where('company_id', $companyId)->whereNotNull('source_id')->count() - $before,
            'issues' => PostingIssue::query()->where('company_id', $companyId)->whereNull('resolved_at')->count(),
        ];
    }

    /** Where something lands: its own mapping, else the platform's account for it. */
    private function mapped(string $companyId, string $kind, ?string $ref, string $fallback): string
    {
        if ($ref !== null) {
            $id = Mapping::query()->where('company_id', $companyId)->where('kind', $kind)->where('ref', $ref)->value('account_id');
            if (is_string($id) && Account::query()->whereKey($id)->whereNull('archived_at')->exists()) {
                return $id;
            }
        }

        return $this->accounts->system($companyId, $fallback)->id;
    }

    /**
     * A line from a signed amount: positive is a debit, negative a credit, zero is dropped later.
     *
     * @return array{account_id: string, debit_minor: int, credit_minor: int, description: string|null, contact_type: string|null, contact_id: string|null, vat_code: string|null}
     */
    private function line(string $account, int $signed, ?string $description = null, ?string $contactType = null, ?string $contactId = null, ?string $vat = null): array
    {
        return ['account_id' => $account, 'debit_minor' => max($signed, 0), 'credit_minor' => max(-$signed, 0), 'description' => $description,
            'contact_type' => $contactId !== null ? $contactType : null, 'contact_id' => $contactId, 'vat_code' => $vat];
    }

    /**
     * @param  list<array{account_id: string, debit_minor: int, credit_minor: int, description: string|null, contact_type: string|null, contact_id: string|null, vat_code: string|null}>  $lines
     */
    private function post(Book $book, string $date, string $kind, string $memo, array $lines, string $sourceType, string $sourceId): ?string
    {
        $day = CarbonImmutable::parse($date);
        if ($day->lt(CarbonImmutable::parse($book->starts_on->toDateString()))) {
            return null; // before the books start here: part of the opening balances
        }
        if ($book->lock_date !== null && $day->lte($book->lock_date)) {
            $memo .= ' (dated '.$day->format('j M Y').'; posted on the first open day because that month was closed)';
            $date = CarbonImmutable::parse($book->lock_date->toDateString())->addDay()->toDateString();
        }
        $lines = array_values(array_filter($lines, static fn (array $l): bool => $l['debit_minor'] > 0 || $l['credit_minor'] > 0));
        if (count($lines) < 2) {
            return null; // nothing to post (a zero document)
        }

        return $this->ledger->post($book->company_id, $date, $kind, $memo, $lines, ['type' => $sourceType, 'id' => $sourceId])->id;
    }

    /**
     * Run a posting; write down what went wrong instead of throwing.
     *
     * @param  callable(Book): ?string  $work
     * @param  callable(): string  $label
     */
    private function attempt(string $companyId, string $type, string $id, callable $work, callable $label): void
    {
        $book = $this->books->find($companyId);
        if ($book === null) {
            return; // no books yet: catchUp() posts it when they're set up
        }
        try {
            $work($book);
            PostingIssue::query()->where('company_id', $companyId)->where('source_type', $type)->where('source_id', $id)->whereNull('resolved_at')->update(['resolved_at' => now()]);
        } catch (ProblemException|QueryException $e) {
            $problem = $e instanceof ProblemException ? $e->detail : 'The books refused it. Try again; if it keeps happening, tell support.';
            $issue = PostingIssue::query()->where('company_id', $companyId)->where('source_type', $type)->where('source_id', $id)->first();
            if ($issue === null) {
                PostingIssue::query()->create(['company_id' => $companyId, 'source_type' => $type, 'source_id' => $id, 'label' => mb_substr($label(), 0, 160), 'problem' => mb_substr($problem, 0, 300)]);
            } else {
                $issue->fill(['problem' => mb_substr($problem, 0, 300), 'tries' => $issue->tries + 1, 'resolved_at' => null])->save();
            }
            if ($e instanceof QueryException) {
                report($e);
            }
        }
    }

    private function labelFor(string $type, string $id): string
    {
        $doc = $type === 'invoice' ? $this->sales->document($id) : null;

        return $doc !== null ? ($doc['kind'] === 'credit_note' ? 'Credit note ' : 'Invoice ').$doc['number'] : 'An invoice';
    }

    public static function methodLabel(string $method): string
    {
        return match ($method) {
            'eft' => 'EFT', 'card' => 'Card', 'paystack' => 'Paystack', 'payfast' => 'PayFast', 'yoco' => 'Yoco', 'ozow' => 'Ozow', 'peach' => 'Peach Payments',
            'ikhokha' => 'iKhokha', 'netcash' => 'Netcash', 'stripe' => 'Stripe', 'paypal' => 'PayPal', 'cash' => 'Cash', default => 'Other',
        };
    }
}
