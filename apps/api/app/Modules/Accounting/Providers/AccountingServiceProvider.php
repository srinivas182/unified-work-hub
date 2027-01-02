<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Providers;

use App\Modules\Accounting\Console\RunAccountingSyncsCommand;
use App\Modules\Accounting\Console\SyncBankFeedsCommand;
use App\Modules\Accounting\Listeners\PostToLedger;
use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Events\PaymentReceived;
use App\Modules\Billing\Events\PaymentRemoved;
use App\Modules\Expenses\Events\ExpenseApproved;
use App\Modules\Expenses\Events\ExpensePaid;
use App\Modules\Payroll\Events\PayRunFinalised;
use App\Modules\Payroll\Events\PayRunUndone;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Purchasing\Events\SupplierInvoicePaid;
use App\Modules\Purchasing\Events\SupplierPaymentRemoved;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Accounting: the books inside the platform (Sprint 32, ADR-0086 to ADR-0089; banking Sprint 33, ADR-0090 to ADR-0092; sync Sprint 36, ADR-0099). */
final class AccountingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(InvoiceIssued::class, [PostToLedger::class, 'invoiceIssued']);
        Event::listen(PaymentReceived::class, [PostToLedger::class, 'paymentReceived']);
        Event::listen(PaymentRemoved::class, [PostToLedger::class, 'paymentRemoved']);
        Event::listen(SupplierInvoiceConfirmed::class, [PostToLedger::class, 'supplierInvoiceConfirmed']);
        Event::listen(SupplierInvoicePaid::class, [PostToLedger::class, 'supplierInvoicePaid']);
        Event::listen(SupplierPaymentRemoved::class, [PostToLedger::class, 'supplierPaymentRemoved']);
        Event::listen(PayRunFinalised::class, [PostToLedger::class, 'payRunFinalised']);
        Event::listen(PayRunUndone::class, [PostToLedger::class, 'payRunUndone']);
        Event::listen(ExpenseApproved::class, [PostToLedger::class, 'expenseApproved']);
        Event::listen(ExpensePaid::class, [PostToLedger::class, 'expensePaid']);
        if ($this->app->runningInConsole()) {
            $this->commands([SyncBankFeedsCommand::class, RunAccountingSyncsCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Sprint 33C: bank feeds fetch new transactions every six hours; nobody runs this by hand.
            $schedule->command('accounting:sync-bank-feeds')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
            // Sprint 36A: Xero, Sage and QuickBooks sync every half hour per company.
            $schedule->command('accounting:run-syncs')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
        });
    }
}
