<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Providers;

use App\Modules\Bookings\Console\SendBookingRemindersCommand;
use App\Modules\Bookings\Insights\BookingInsight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Online bookings (Sprint 43A, ADR-0121). */
final class BookingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([BookingInsight::class], ModuleInsight::TAG);
    }

    public function boot(): void
    {
        // The public page: browsing is generous, booking is not.
        RateLimiter::for('booking-page', fn (Request $r): Limit => Limit::perMinute(120)->by('booking-page:'.$r->ip()));
        RateLimiter::for('booking-make', fn (Request $r): array => [Limit::perMinute(5)->by('booking-make:'.$r->ip()), Limit::perHour(20)->by('booking-make-h:'.$r->ip())]);
        if ($this->app->runningInConsole()) {
            $this->commands([SendBookingRemindersCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('bookings:remind')->hourlyAt(5)->onOneServer()->withoutOverlapping();
        });
    }
}
