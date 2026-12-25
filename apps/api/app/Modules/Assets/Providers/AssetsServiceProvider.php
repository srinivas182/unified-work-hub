<?php

declare(strict_types=1);

namespace App\Modules\Assets\Providers;

use App\Modules\Assets\Console\RunAssetsDueCommand;
use App\Modules\Assets\Privacy\TripsPersonalData;
use App\Modules\Assets\Services\Maintenance;
use App\Modules\Work\Events\JobClosed;
use App\Support\Privacy\PersonalDataSources;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Assets, maintenance and fleet (Sprint 41, ADR-0115 to ADR-0117). */
final class AssetsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([TripsPersonalData::class], PersonalDataSources::TAG);
    }

    public function boot(): void
    {
        Event::listen(JobClosed::class, [Maintenance::class, 'jobClosed']);
        if ($this->app->runningInConsole()) {
            $this->commands([RunAssetsDueCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('assets:due')->dailyAt('06:50')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
    }
}
