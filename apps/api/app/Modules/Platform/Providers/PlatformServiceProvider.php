<?php

declare(strict_types=1);

namespace App\Modules\Platform\Providers;

use App\Modules\Platform\Console\ReencryptData;
use App\Modules\Platform\Console\RestoreGroup;
use App\Modules\Platform\Console\ScaleTest;
use App\Modules\Platform\Services\GroupMove;
use App\Modules\Platform\Services\HealthCheck;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;

final class PlatformServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Live updates (Sprint 9): POST /api/v1/broadcasting/auth signs private
        // and presence channels for the signed-in member. Each module defines
        // who may join its channels in its routes/channels.php.
        if ($this->app->runningInConsole()) {
            $this->commands([RestoreGroup::class, ScaleTest::class, ReencryptData::class]); // Sprint 31B: one group back from a backup; Sprint 47A-3: the scale test
        }

        Broadcast::routes(['prefix' => 'api/v1', 'middleware' => ['api', 'tenant', 'auth:sanctum', 'member'], 'as' => 'api.v1.']);

        // A heartbeat each minute proves the scheduler runs (see HealthCheck::background).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(static fn () => Cache::put(HealthCheck::HEARTBEAT_KEY, time(), 600))
                ->everyMinute()->name('scheduler-heartbeat')->onOneServer();
            // Sprint 47A-2: a workspace that moved away is cleared from the old cell after 7 days.
            $schedule->call(static fn () => app(GroupMove::class)->purgeOld())->dailyAt('02:40')->name('moves-purge')->onOneServer();
        });
    }
}
