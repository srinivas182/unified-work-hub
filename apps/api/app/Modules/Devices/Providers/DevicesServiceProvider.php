<?php

declare(strict_types=1);

namespace App\Modules\Devices\Providers;

use App\Modules\Devices\Console\RunDevicesDueCommand;
use App\Modules\Devices\Insights\DeviceInsight;
use App\Modules\Devices\Services\ContractTargets;
use App\Support\Insights\ModuleInsight;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/** Client IT (Sprint 28C): devices, support contracts and maintenance visits. */
final class DevicesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([DeviceInsight::class], ModuleInsight::TAG);
        // The client's contract sets the time targets on their tickets (Targets asks every tagged source).
        $this->app->tag([ContractTargets::class], 'uwh.target-overrides');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([RunDevicesDueCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('devices:due')->dailyAt('06:40')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
    }
}
