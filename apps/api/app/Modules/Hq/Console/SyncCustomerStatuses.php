<?php

declare(strict_types=1);

namespace App\Modules\Hq\Console;

use App\Modules\Hq\Jobs\SyncCustomerStatus;
use App\Modules\Hq\Models\Subscription;
use Illuminate\Console\Command;

/** Puts every customer's Trial or Active status in step with their subscription (2 Jan 2027). */
final class SyncCustomerStatuses extends Command
{
    protected $signature = 'hq:sync-customer-status';

    protected $description = 'Match each customer’s Trial or Active status to their subscription';

    public function handle(): int
    {
        $count = 0;
        foreach (Subscription::query()->whereIn('status', ['trial', 'active', 'past_due'])->pluck('group_id') as $groupId) {
            SyncCustomerStatus::dispatch((string) $groupId);
            $count++;
        }
        $this->info("Queued {$count} checks.");

        return self::SUCCESS;
    }
}
