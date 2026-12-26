<?php

declare(strict_types=1);

namespace App\Modules\Leave\Providers;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Inbox\Events\MessageReceived;
use App\Modules\Leave\Contracts\AwayDays;
use App\Modules\Leave\Contracts\LeaveForPay;
use App\Modules\Leave\Insights\LeaveInsight;
use App\Modules\Leave\Privacy\LeavePersonalData;
use App\Modules\Leave\Services\AwayDaysLookup;
use App\Modules\Leave\Services\LeaveForPayLookup;
use App\Modules\Leave\Services\LeaveRequests;
use App\Modules\Leave\Services\Ledger;
use App\Modules\Leave\Summaries\StaffLeaveSummary;
use App\Support\Insights\ModuleInsight;
use App\Support\Privacy\PersonalDataSources;
use App\Support\Summaries\RecordSummary;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class LeaveServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([StaffLeaveSummary::class], RecordSummary::TAG);
        $this->app->tag([LeaveInsight::class], ModuleInsight::TAG);
        $this->app->bind(LeaveForPay::class, LeaveForPayLookup::class);
        $this->app->bind(AwayDays::class, AwayDaysLookup::class);
        $this->app->tag([LeavePersonalData::class], PersonalDataSources::TAG);
        // One per request, shared by the leave services so a team loads in a few queries.
        $this->app->scoped(Ledger::class);
    }

    public function boot(): void
    {
        Event::listen(ApprovalDecided::class, [LeaveRequests::class, 'decided']);
        Event::listen(MessageReceived::class, [LeaveRequests::class, 'fromWhatsApp']);
    }
}
