<?php

declare(strict_types=1);

namespace App\Modules\Clients\Providers;

use App\Modules\Clients\Console\ExpireClientDocumentsCommand;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Clients\Insights\ClientInsight;
use App\Modules\Clients\Services\Directory;
use App\Modules\Clients\Summaries\ClientSummary;
use App\Support\Insights\ModuleInsight;
use App\Support\Summaries\RecordSummary;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class ClientsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([ClientSummary::class], RecordSummary::TAG);
        $this->app->tag([ClientInsight::class], ModuleInsight::TAG);
        $this->app->bind(ClientDirectory::class, Directory::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ExpireClientDocumentsCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Sprint 27A: accepted FICA documents that ran out are asked for again.
            $schedule->command('clients:expire-documents')->dailyAt('06:30')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
    }
}
