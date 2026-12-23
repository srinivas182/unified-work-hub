<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Jobs;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Services\InvoiceReading;
use App\Modules\Purchasing\Services\SupplierInvoices;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Reads and routes one supplier invoice in the background (Sprint 23C). */
final class ReadSupplierInvoice implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $groupId, public string $invoiceId, public ?string $addressCompanyId) {}

    public function handle(TenantContextManager $tenancy, Organisations $organisations, InvoiceReading $reading, SupplierInvoices $invoices): void
    {
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), function () use ($reading, $invoices): void {
            $invoice = SupplierInvoice::query()->find($this->invoiceId);
            if (! $invoice instanceof SupplierInvoice || $invoice->status !== SupplierInvoice::READING) {
                return;
            }
            $reading->read($invoice, $invoices->bytes($invoice), $this->addressCompanyId);
        });
    }
}
