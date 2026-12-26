<?php

declare(strict_types=1);

namespace App\Modules\Property\Providers;

use App\Modules\Property\Console\SendLeaseRemindersCommand;
use App\Modules\Property\Insights\PropertyInsight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/** Property (Sprint 28A): units, leases, repairs and inspections. */
final class PropertyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([PropertyInsight::class], ModuleInsight::TAG);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SendLeaseRemindersCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('property:lease-reminders')->dailyAt('07:10')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
    }
}
