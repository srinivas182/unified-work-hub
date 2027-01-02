<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Providers;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Payroll\Insights\PayrollInsight;
use App\Modules\Payroll\Listeners\PayrollLeavers;
use App\Modules\Payroll\Privacy\PayrollPersonalData;
use App\Modules\Payroll\Services\PayRuns;
use App\Modules\Staff\Events\StaffLeaving;
use App\Modules\Staff\Events\StaffLeft;
use App\Support\Insights\ModuleInsight;
use App\Support\Privacy\PersonalDataSources;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Payroll (Sprints 37–38, ADR-0102 to ADR-0107). */
final class PayrollServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([PayrollInsight::class], ModuleInsight::TAG);
        $this->app->tag([PayrollPersonalData::class], PersonalDataSources::TAG);
    }

    public function boot(): void
    {
        Event::listen(ApprovalDecided::class, [PayRuns::class, 'decided']);
        // Leavers: no pay for periods after their last day; marked left once it's over.
        Event::listen(StaffLeaving::class, [PayrollLeavers::class, 'leaving']);
        Event::listen(StaffLeft::class, [PayrollLeavers::class, 'left']);
    }
}
