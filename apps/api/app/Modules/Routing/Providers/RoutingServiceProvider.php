<?php

declare(strict_types=1);

namespace App\Modules\Routing\Providers;

use App\Modules\Inbox\Events\MessageReceived;
use App\Modules\Routing\Console\ChaseTriageCommand;
use App\Modules\Routing\Contracts\RoutingDrafts;
use App\Modules\Routing\Listeners\RouteNewRequest;
use App\Modules\Routing\Services\DraftsForModules;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class RoutingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RoutingDrafts::class, DraftsForModules::class);
    }

    public function boot(): void
    {
        Event::listen(MessageReceived::class, RouteNewRequest::class);

        if ($this->app->runningInConsole()) {
            $this->commands([ChaseTriageCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('routing:chase')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
        });
    }
}
