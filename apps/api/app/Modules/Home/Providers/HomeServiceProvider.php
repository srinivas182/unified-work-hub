<?php

declare(strict_types=1);

namespace App\Modules\Home\Providers;

use App\Modules\Home\Console\SendMorningSummaries;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class HomeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SendMorningSummaries::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('home:morning')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
        });
    }
}
