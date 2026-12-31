<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Providers;

use App\Modules\Clients\Contracts\ClientTimelineSource;
use App\Modules\Inbox\Console\CleanPossibleSpam;
use App\Modules\Inbox\Console\SyncMailboxes;
use App\Modules\Inbox\Contracts\ClientMessages;
use App\Modules\Inbox\Contracts\ForwardingAddresses;
use App\Modules\Inbox\Contracts\InboundMailHandler;
use App\Modules\Inbox\Contracts\InboxFiles;
use App\Modules\Inbox\Contracts\InboxOverview;
use App\Modules\Inbox\Contracts\InboxRouting;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\Insights\InboxInsight;
use App\Modules\Inbox\Listeners\FollowJobTransfer;
use App\Modules\Inbox\Listeners\GiveEveryoneAnAddress;
use App\Modules\Inbox\Listeners\TellClientAboutJob;
use App\Modules\Inbox\Services\ClientMessenger;
use App\Modules\Inbox\Services\InboundRouter;
use App\Modules\Inbox\Services\InboxClientTimeline;
use App\Modules\Inbox\Services\InboxFileReader;
use App\Modules\Inbox\Services\InboxIntegrationSource;
use App\Modules\Inbox\Services\InboxOverviewService;
use App\Modules\Inbox\Services\ReadableAddresses;
use App\Modules\Inbox\Services\RoutingBridge;
use App\Modules\Inbox\Services\WhatsAppActionSender;
use App\Modules\Integrations\Contracts\IntegrationSource;
use App\Modules\Organisation\Events\CompanyCreated;
use App\Modules\Organisation\Events\GroupCreated;
use App\Modules\Work\Events\JobStatusChanged;
use App\Modules\Work\Events\JobTransferred;
use App\Support\Insights\ModuleInsight;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class InboxServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([InboxInsight::class], ModuleInsight::TAG);
        $this->app->bind(WhatsAppActions::class, WhatsAppActionSender::class);
        $this->app->bind(InboxFiles::class, InboxFileReader::class);
        $this->app->bind(ClientMessages::class, ClientMessenger::class);
        $this->app->bind(InboxOverview::class, InboxOverviewService::class);
        $this->app->bind(InboxRouting::class, RoutingBridge::class);
        $this->app->bind(ForwardingAddresses::class, ReadableAddresses::class);
        $this->app->tag([InboxIntegrationSource::class], IntegrationSource::TAG);
        $this->app->tag([InboxClientTimeline::class], ClientTimelineSource::TAG);
        $this->app->when(InboundRouter::class)->needs('$handlers')->giveTagged(InboundMailHandler::TAG);
    }

    public function boot(): void
    {
        Event::listen(JobStatusChanged::class, TellClientAboutJob::class);
        Event::listen(JobTransferred::class, FollowJobTransfer::class);
        Event::listen(GroupCreated::class, GiveEveryoneAnAddress::class);
        Event::listen(CompanyCreated::class, GiveEveryoneAnAddress::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncMailboxes::class, CleanPossibleSpam::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('inbox:sync')
                ->cron('*/'.max(1, (int) config('uwh.inbox.sync_every_minutes')).' * * * *')
                ->onOneServer()->withoutOverlapping();
            $schedule->command('inbox:clean-spam')->dailyAt('02:40')->onOneServer()->withoutOverlapping();
        });
    }
}
