<?php

declare(strict_types=1);

namespace App\Modules\Setup\Providers;

use App\Modules\Identity\Events\DemoKept;
use App\Modules\Identity\Events\WorkspaceSignedUp;
use App\Modules\Setup\Console\PauseDemosCommand;
use App\Modules\Setup\Console\SendGettingStartedTipsCommand;
use App\Modules\Setup\Listeners\KeepDemoHub;
use App\Modules\Setup\Listeners\StartGettingStarted;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Setup from a description (Sprint 17) and getting started after sign-up (Sprint 29B). */
final class SetupServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(WorkspaceSignedUp::class, StartGettingStarted::class);
        Event::listen(DemoKept::class, KeepDemoHub::class);
        if ($this->app->runningInConsole()) {
            $this->commands([SendGettingStartedTipsCommand::class, PauseDemosCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Mid-morning, when owners are at their desks.
            $schedule->command('setup:pause-demos')->dailyAt('03:10')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
            $schedule->command('setup:getting-started-tips')->dailyAt('09:40')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
    }
}
