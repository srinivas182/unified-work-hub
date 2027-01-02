<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Listeners;

use App\Modules\Accounting\Services\AutoPosting;
use App\Modules\Billing\Contracts\SalesDocuments;
use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Events\PaymentReceived;
use App\Modules\Billing\Events\PaymentRemoved;
use App\Modules\Expenses\Events\ExpenseApproved;
use App\Modules\Expenses\Events\ExpensePaid;
use App\Modules\Payroll\Events\PayRunFinalised;
use App\Modules\Payroll\Events\PayRunUndone;
use App\Modules\Purchasing\Contracts\PurchaseDocuments;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Purchasing\Events\SupplierInvoicePaid;
use App\Modules\Purchasing\Events\SupplierPaymentRemoved;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/** Posts what happens elsewhere to the books, once the work it comes from is saved (Sprint 32C). */
final readonly class PostToLedger implements ShouldHandleEventsAfterCommit
{
    public function __construct(private AutoPosting $posting, private SalesDocuments $sales, private PurchaseDocuments $purchases) {}

    public function invoiceIssued(InvoiceIssued $e): void
    {
        $this->posting->invoice($e->companyId, $e->invoiceId);
    }

    public function paymentReceived(PaymentReceived $e): void
    {
        $doc = $this->sales->document($e->invoiceId);
        $this->posting->payment($e->companyId, $e->paymentId, $e->amountMinor, $e->method, $e->receivedOn, $doc['number'] ?? null, $doc['client_id'] ?? null);
    }

    public function paymentRemoved(PaymentRemoved $e): void
    {
        $this->posting->paymentRemoved($e->companyId, $e->paymentId);
    }

    public function payRunFinalised(PayRunFinalised $e): void
    {
        $this->posting->payRun($e->companyId, $e->postingRef ?? $e->runId, ['label' => $e->label, 'pay_date' => $e->payDate, 'gross' => $e->grossMinor, 'paye' => $e->payeMinor,
            'uif_employee' => $e->uifEmployeeMinor, 'uif_employer' => $e->uifEmployerMinor, 'sdl' => $e->sdlMinor, 'deductions' => $e->deductionsMinor,
            'employer' => $e->employerMinor, 'net' => $e->netMinor]);
    }

    public function payRunUndone(PayRunUndone $e): void
    {
        $this->posting->payRunUndone($e->companyId, $e->postingRef, $e->reason);
    }

    public function expenseApproved(ExpenseApproved $e): void
    {
        $this->posting->expenseClaim($e->companyId, $e->claimId, $e->spentOn, $e->category, $e->totalMinor, $e->vatMinor, $e->memo, $e->accountCode);
    }

    public function expensePaid(ExpensePaid $e): void
    {
        $this->posting->expensePaid($e->companyId, $e->claimId, $e->paidOn, $e->totalMinor, $e->memo);
    }

    public function supplierInvoiceConfirmed(SupplierInvoiceConfirmed $e): void
    {
        $doc = $this->purchases->document($e->invoiceId) ?? [
            'id' => $e->invoiceId, 'supplier_id' => $e->supplierId, 'supplier' => null, 'invoice_number' => null,
            'invoice_date' => $e->invoiceDate, 'net_minor' => $e->subtotalMinor, 'vat_minor' => $e->vatMinor, 'total_minor' => $e->totalMinor,
        ];
        $this->posting->supplierInvoice($e->companyId, $e->invoiceId, $doc);
    }

    public function supplierInvoicePaid(SupplierInvoicePaid $e): void
    {
        if ($e->source === 'bank') {
            return; // the matched bank line already posted it
        }
        $this->posting->supplierPayment($e->companyId, $e->paymentId, $e->supplierId, $e->supplierName, $e->invoiceNumber, $e->amountMinor, $e->paidOn);
    }

    public function supplierPaymentRemoved(SupplierPaymentRemoved $e): void
    {
        $this->posting->supplierPaymentRemoved($e->companyId, $e->paymentId);
    }
}
