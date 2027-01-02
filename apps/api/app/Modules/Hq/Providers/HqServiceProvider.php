<?php

declare(strict_types=1);

namespace App\Modules\Hq\Providers;

use App\Modules\ControlPlane\Events\CellReady;
use App\Modules\ControlPlane\Events\CustomerAdded;
use App\Modules\ControlPlane\Events\GroupMoved;
use App\Modules\Hq\Console\CheckCells;
use App\Modules\Hq\Console\CreateHqStaff;
use App\Modules\Hq\Console\CreateIndustryPages;
use App\Modules\Hq\Console\CreateSamplePackages;
use App\Modules\Hq\Console\DeleteCancelledData;
use App\Modules\Hq\Console\DraftSiteContent;
use App\Modules\Hq\Console\EndSignUpTrials;
use App\Modules\Hq\Console\PurgeWebsiteRecords;
use App\Modules\Hq\Console\RefreshAllEntitlements;
use App\Modules\Hq\Console\RunBilling;
use App\Modules\Hq\Console\ShowPackages;
use App\Modules\Hq\Console\SyncCustomerStatuses;
use App\Modules\Hq\Http\Middleware\EnsureHqStaff;
use App\Modules\Hq\Http\Middleware\EnsurePartner;
use App\Modules\Hq\Listeners\CreditReferringPartner;
use App\Modules\Hq\Listeners\RecordCellReady;
use App\Modules\Hq\Listeners\RecordGroupMoved;
use App\Modules\Hq\Listeners\StartSignUpTrial;
use App\Modules\Hq\Services\SecurityAlertInbox;
use App\Support\Security\Alerts\SecurityAlertRaised;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class HqServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        $router->aliasMiddleware('hq', EnsureHqStaff::class);
        $router->aliasMiddleware('partner', EnsurePartner::class);
        RateLimiter::for('hq-sign-in', fn (Request $r): Limit => Limit::perMinute(10)->by('hq-sign-in:'.$r->ip()));

        Event::listen(CustomerAdded::class, StartSignUpTrial::class);
        Event::listen(CustomerAdded::class, CreditReferringPartner::class);
        Event::listen(CellReady::class, RecordCellReady::class);
        Event::listen(GroupMoved::class, RecordGroupMoved::class);
        // Sprint 54D: alerts raised on the control plane itself.
        Event::listen(SecurityAlertRaised::class, fn (SecurityAlertRaised $e) => $this->app->make(SecurityAlertInbox::class)->receive($e->id, $e->cell, $e->alert));
        if ($this->app->runningInConsole()) {
            $this->commands([SyncCustomerStatuses::class, CreateHqStaff::class, EndSignUpTrials::class, RunBilling::class, PurgeWebsiteRecords::class, CheckCells::class, DeleteCancelledData::class, DraftSiteContent::class, CreateIndustryPages::class, ShowPackages::class, CreateSamplePackages::class, RefreshAllEntitlements::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Before anyone opens their hub, so the package is right for the day (Sprint 29B).
            $schedule->command('hq:end-sign-up-trials')->dailyAt('00:20')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
            // Monthly charges and retries early in the morning, after the night's bank runs (Sprint 29C).
            $schedule->command('hq:sync-customer-status')->hourly()->onOneServer()->withoutOverlapping();
            $schedule->command('hq:billing')->dailyAt('06:05')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
            // POPIA retention for website demo bookings and questions (Sprint 30E).
            // The public status page: every cell checked each minute (Sprint 31B).
            $schedule->command('hq:check-cells')->everyMinute()->onOneServer()->withoutOverlapping();
            // POPIA (Sprint 53I): emails, then deletions due; does nothing while HQ's switch is off.
            $schedule->command('hq:delete-cancelled-data')->dailyAt('03:10')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
            $schedule->command('hq:purge-website')->dailyAt('02:40')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
            // The AI content engine drafts the day's pages and posts for review (Sprint 55D).
            $schedule->command('hq:draft-site-content')->dailyAt('05:30')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
    }
}
