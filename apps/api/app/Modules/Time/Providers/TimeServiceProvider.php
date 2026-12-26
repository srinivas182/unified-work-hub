<?php

declare(strict_types=1);

namespace App\Modules\Time\Providers;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Billing\Events\InvoiceDeleted;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Site\Events\VariationApproved;
use App\Modules\Time\Contracts\ApprovedTime;
use App\Modules\Time\Contracts\JobHours;
use App\Modules\Time\Insights\TimeInsight;
use App\Modules\Time\Listeners\GrowBudgetForVariation;
use App\Modules\Time\Services\ApprovedTimeLookup;
use App\Modules\Time\Services\Costing;
use App\Modules\Time\Services\JobHoursLookup;
use App\Modules\Time\Services\Timesheets;
use App\Modules\Time\Summaries\JobTimeSummary;
use App\Support\Insights\ModuleInsight;
use App\Support\Summaries\RecordSummary;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class TimeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([JobTimeSummary::class], RecordSummary::TAG);
        $this->app->tag([TimeInsight::class], ModuleInsight::TAG);
        $this->app->bind(JobHours::class, JobHoursLookup::class);
        $this->app->bind(ApprovedTime::class, ApprovedTimeLookup::class);
    }

    public function boot(): void
    {
        Event::listen(ApprovalDecided::class, [Timesheets::class, 'decided']);
        Event::listen(SupplierInvoiceConfirmed::class, [Costing::class, 'supplierInvoiceConfirmed']);
        Event::listen(InvoiceDeleted::class, [Costing::class, 'invoiceDeleted']);
        Event::listen(VariationApproved::class, GrowBudgetForVariation::class);
    }
}
