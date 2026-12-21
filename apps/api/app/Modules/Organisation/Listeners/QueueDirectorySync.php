<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Listeners;

use App\Modules\Organisation\Events\GroupCreated;
use App\Modules\Organisation\Jobs\SyncGroupToDirectory;

final class QueueDirectorySync
{
    public function handle(GroupCreated $event): void
    {
        SyncGroupToDirectory::dispatch($event->groupId);
    }
}
