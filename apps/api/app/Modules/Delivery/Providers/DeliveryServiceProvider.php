<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Providers;

use App\Modules\Delivery\Console\SendFleetRemindersCommand;
use App\Modules\Delivery\Contracts\DeliveryVans;
use App\Modules\Delivery\Insights\DeliveryInsight;
use App\Modules\Delivery\Insights\FleetInsight;
use App\Modules\Delivery\Services\DeliveryVansService;
use App\Support\Insights\ModuleInsight;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/** Deliveries (Sprint 28B): stops, the dispatch board, proof, tracking and fleet reminders. */
final class DeliveryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([DeliveryInsight::class, FleetInsight::class], ModuleInsight::TAG);
        // Vans move into Equipment (Sprint 41B, ADR-0116).
        $this->app->bind(DeliveryVans::class, DeliveryVansService::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SendFleetRemindersCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('delivery:fleet-reminders')->dailyAt('07:20')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
    }
}
