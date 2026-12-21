<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Providers;

use App\Modules\Calendar\Console\SyncCalendars;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class CalendarServiceProvider extends ServiceProvider
{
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
