<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Providers;

use App\Modules\Inbox\Console\SyncMailboxes;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class InboxServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SyncMailboxes::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('inbox:sync')
                ->cron('*/'.max(1, (int) config('uwh.inbox.sync_every_minutes')).' * * * *')
                ->onOneServer()->withoutOverlapping();
        });
    }
}
