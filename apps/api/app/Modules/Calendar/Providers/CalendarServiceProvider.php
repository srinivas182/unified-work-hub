<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Providers;

use App\Modules\Calendar\Console\SyncCalendars;
use App\Modules\Calendar\Contracts\AwayTime;
use App\Modules\Calendar\Contracts\BusyTimes;
use App\Modules\Calendar\Contracts\VisitTime;
use App\Modules\Calendar\Services\AwayBlocks;
use App\Modules\Calendar\Services\BusyLookup;
use App\Modules\Calendar\Services\CalendarIntegrationSource;
use App\Modules\Calendar\Services\VisitBlocks;
use App\Modules\Integrations\Contracts\IntegrationSource;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class CalendarServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([CalendarIntegrationSource::class], IntegrationSource::TAG);
        $this->app->bind(AwayTime::class, AwayBlocks::class);
        $this->app->bind(VisitTime::class, VisitBlocks::class);
        $this->app->bind(BusyTimes::class, BusyLookup::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SyncCalendars::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('calendar:sync')
                ->cron('*/'.max(1, (int) config('uwh.calendar.sync_every_minutes')).' * * * *')
                ->onOneServer()->withoutOverlapping();
        });
    }
}
