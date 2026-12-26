<?php

declare(strict_types=1);

namespace App\Modules\Targets\Providers;

use App\Modules\Targets\Console\CheckTargets;
use App\Modules\Targets\Contracts\TimeTargets;
use App\Modules\Targets\Contracts\WorkingTime;
use App\Modules\Targets\Listeners\FollowJobPriority;
use App\Modules\Targets\Listeners\FollowJobStatus;
use App\Modules\Targets\Listeners\FollowJobTransfer;
use App\Modules\Targets\Listeners\StartTimeTargets;
use App\Modules\Targets\Services\TargetOverview;
use App\Modules\Targets\Services\WorkingClock;
use App\Modules\Targets\Setup\TargetSetupSection;
use App\Modules\Work\Events\JobCreated;
use App\Modules\Work\Events\JobPriorityChanged;
use App\Modules\Work\Events\JobStatusChanged;
use App\Modules\Work\Events\JobTransferred;
use App\Support\Setup\SetupSection;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class TargetsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([TargetSetupSection::class], SetupSection::TAG);
        $this->app->scoped(WorkingClock::class);
        $this->app->bind(WorkingTime::class, WorkingClock::class);
        $this->app->bind(TimeTargets::class, TargetOverview::class);
    }

    public function boot(): void
    {
        Event::listen(JobCreated::class, StartTimeTargets::class);
        Event::listen(JobStatusChanged::class, FollowJobStatus::class);
        Event::listen(JobPriorityChanged::class, FollowJobPriority::class);
        Event::listen(JobTransferred::class, FollowJobTransfer::class);

        if ($this->app->runningInConsole()) {
            $this->commands([CheckTargets::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('targets:check')->everyMinute()->onOneServer()->withoutOverlapping();
        });
    }
}
