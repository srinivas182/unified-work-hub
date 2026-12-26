<?php

declare(strict_types=1);

namespace App\Modules\Sales\Providers;

use App\Modules\Billing\Events\QuoteAccepted;
use App\Modules\Clients\Contracts\ClientTimelineSource;
use App\Modules\Inbox\Events\WhatsAppActionPressed;
use App\Modules\Sales\Console\SendFollowUpsCommand;
use App\Modules\Sales\Contracts\DealDirectory;
use App\Modules\Sales\Contracts\Leads;
use App\Modules\Sales\Insights\SalesInsight;
use App\Modules\Sales\Listeners\FollowUpFromWhatsApp;
use App\Modules\Sales\Listeners\WinDealFromQuote;
use App\Modules\Sales\Services\DealLookup;
use App\Modules\Sales\Services\LeadService;
use App\Modules\Sales\Services\SalesClientTimeline;
use App\Support\Insights\ModuleInsight;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class SalesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([SalesInsight::class], ModuleInsight::TAG);
        $this->app->tag([SalesClientTimeline::class], ClientTimelineSource::TAG);
        $this->app->bind(Leads::class, LeadService::class);
        $this->app->bind(DealDirectory::class, DealLookup::class);
    }

    public function boot(): void
    {
        Event::listen(WhatsAppActionPressed::class, FollowUpFromWhatsApp::class);
        Event::listen(QuoteAccepted::class, WinDealFromQuote::class);
        if ($this->app->runningInConsole()) {
            $this->commands([SendFollowUpsCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('sales:follow-ups')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
        });
    }
}
