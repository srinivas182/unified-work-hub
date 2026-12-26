<?php

declare(strict_types=1);

namespace App\Modules\Contracts\Providers;

use App\Modules\Contracts\Console\RunContractsDueCommand;
use App\Modules\Contracts\Insights\ContractInsight;
use App\Modules\Contracts\Summaries\ContractSummary;
use App\Support\Insights\ModuleInsight;
use App\Support\Summaries\RecordSummary;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/** Contracts and renewal alerts (Sprint 43B, ADR-0122). */
final class ContractsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([ContractSummary::class], RecordSummary::TAG);
        $this->app->tag([ContractInsight::class], ModuleInsight::TAG);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([RunContractsDueCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('contracts:due')->dailyAt('06:40')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
    }
}
