<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Providers;

use App\Modules\Accounting\Listeners\PostToLedger;
use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Events\PaymentReceived;
use App\Modules\Billing\Events\PaymentRemoved;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Accounting: the books inside the platform (Sprint 32, ADR-0086 to ADR-0089). */
final class AccountingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(InvoiceIssued::class, [PostToLedger::class, 'invoiceIssued']);
        Event::listen(PaymentReceived::class, [PostToLedger::class, 'paymentReceived']);
        Event::listen(PaymentRemoved::class, [PostToLedger::class, 'paymentRemoved']);
        Event::listen(SupplierInvoiceConfirmed::class, [PostToLedger::class, 'supplierInvoiceConfirmed']);
    }
}
