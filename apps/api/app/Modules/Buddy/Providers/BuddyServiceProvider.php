<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Providers;

use App\Modules\Buddy\Console\ExportActionsCommand;
use App\Modules\Buddy\Listeners\BuddyOnWhatsApp;
use App\Modules\Buddy\Services\ActionCatalogue;
use App\Modules\Inbox\Events\MessageReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** My Buddy (Sprint 47B, ADR-0136). */
final class BuddyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(ActionCatalogue::class);
    }

    public function boot(): void
    {
        // Sprint 47B-3: staff can talk to the assistant on the company's WhatsApp number.
        Event::listen(MessageReceived::class, BuddyOnWhatsApp::class);
        if ($this->app->runningInConsole()) {
            $this->commands([ExportActionsCommand::class]);
        }
    }
}
