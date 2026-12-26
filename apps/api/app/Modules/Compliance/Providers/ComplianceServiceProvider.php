<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Providers;

use App\Modules\Compliance\Console\RunComplianceDueCommand;
use App\Modules\Compliance\Contracts\ComplianceStarters;
use App\Modules\Compliance\Insights\ComplianceInsight;
use App\Modules\Compliance\Services\Checks;
use App\Support\Insights\ModuleInsight;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/** Compliance checks and certificates (Sprint 44A, ADR-0124). */
final class ComplianceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([ComplianceInsight::class], ModuleInsight::TAG);
        $this->app->bind(ComplianceStarters::class, Checks::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([RunComplianceDueCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('compliance:due')->dailyAt('06:20')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
    }
}
