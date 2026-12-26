<?php

declare(strict_types=1);

namespace App\Modules\Desk\Providers;

use App\Modules\Desk\Contracts\Tickets;
use App\Modules\Desk\Insights\ArticleInsight;
use App\Modules\Desk\Insights\DeskInsight;
use App\Modules\Desk\Services\ClientPortal;
use App\Modules\Desk\Services\ServiceDesk;
use App\Modules\Inbox\Events\MessageReceived;
use App\Modules\Inbox\Events\ReplySent;
use App\Modules\Inbox\Events\WhatsAppActionPressed;
use App\Modules\Work\Events\JobStatusChanged;
use App\Support\Insights\ModuleInsight;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class DeskServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([DeskInsight::class, ArticleInsight::class], ModuleInsight::TAG);
        $this->app->bind(Tickets::class, ServiceDesk::class);
    }

    public function boot(): void
    {
        Event::listen(JobStatusChanged::class, [ServiceDesk::class, 'workJobChanged']);
        Event::listen(WhatsAppActionPressed::class, [ClientPortal::class, 'fromWhatsApp']);
        Event::listen(MessageReceived::class, [ClientPortal::class, 'fromInbox']);
        Event::listen(ReplySent::class, [ClientPortal::class, 'fromInboxReply']);
    }
}
