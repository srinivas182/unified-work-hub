<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Console;

use App\Modules\Inbox\Jobs\SyncMailbox;
use App\Modules\Inbox\Models\InboxRoute;
use Illuminate\Console\Command;

/** Queues a sync for every connected mailbox in this cell (scheduled every few minutes). */
final class SyncMailboxes extends Command
{
    protected $signature = 'inbox:sync';

    protected $description = 'Bring in new mail from connected Microsoft 365 and Google mailboxes';

    public function handle(): int
    {
        $count = 0;
        InboxRoute::query()->where('key', 'like', 'sync:%')->orderBy('key')
            ->each(function (InboxRoute $route) use (&$count): void {
                SyncMailbox::dispatch($route->group_id, $route->company_id, $route->mailbox_id);
                $count++;
            });
        $this->info("Queued {$count} mailbox syncs.");

        return self::SUCCESS;
    }
}
