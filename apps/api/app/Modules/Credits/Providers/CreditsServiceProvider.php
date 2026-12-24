<?php

declare(strict_types=1);

namespace App\Modules\Credits\Providers;

use App\Modules\Credits\Console\SendStatementsCommand;
use App\Modules\Credits\Contracts\WhatsAppCredits;
use App\Modules\Credits\Services\Credits;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/** WhatsApp credit (Sprint 29D). */
final class CreditsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WhatsAppCredits::class, Credits::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SendStatementsCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('credits:statements')->monthlyOn(1, '08:10')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
    }
}
