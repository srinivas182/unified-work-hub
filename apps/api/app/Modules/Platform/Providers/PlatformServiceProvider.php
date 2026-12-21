<?php

declare(strict_types=1);

namespace App\Modules\Platform\Providers;

use App\Modules\Platform\Services\HealthCheck;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;

final class PlatformServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // A heartbeat each minute proves the scheduler runs (see HealthCheck::background).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(static fn () => Cache::put(HealthCheck::HEARTBEAT_KEY, time(), 600))
                ->everyMinute()->name('scheduler-heartbeat')->onOneServer();
        });
    }
}
