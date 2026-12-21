<?php

declare(strict_types=1);

namespace App\Modules\Audit\Providers;

use App\Modules\Audit\Console\PruneAuditLog;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Audit\Services\DatabaseAuditTrail;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class AuditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditTrail::class, DatabaseAuditTrail::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([PruneAuditLog::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('audit:prune')->dailyAt('02:30')->onOneServer()->withoutOverlapping();
        });
    }
}
