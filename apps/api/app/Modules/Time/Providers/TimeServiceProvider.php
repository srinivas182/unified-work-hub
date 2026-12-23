<?php

declare(strict_types=1);

namespace App\Modules\Time\Providers;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Billing\Events\InvoiceDeleted;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Time\Services\Costing;
use App\Modules\Time\Services\Timesheets;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class TimeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(ApprovalDecided::class, [Timesheets::class, 'decided']);
        Event::listen(SupplierInvoiceConfirmed::class, [Costing::class, 'supplierInvoiceConfirmed']);
        Event::listen(InvoiceDeleted::class, [Costing::class, 'invoiceDeleted']);
    }
}
