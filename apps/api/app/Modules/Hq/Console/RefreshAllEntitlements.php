<?php

declare(strict_types=1);

namespace App\Modules\Hq\Console;

use App\Modules\Hq\Jobs\RefreshEntitlements;
use App\Modules\Hq\Models\Subscription;
use Illuminate\Console\Command;

/**
 * Sends every workspace its package again (modules, limits, AI credits), in
 * the background. For after a change to what a package carries, such as AI
 * credits (R2, ADR-0168); safe to run again.
 */
final class RefreshAllEntitlements extends Command
{
    protected $signature = 'hq:refresh-entitlements';

    protected $description = 'Send every workspace its package again (modules, limits, AI credits)';

    public function handle(): int
    {
        $groups = Subscription::query()->pluck('group_id');
        foreach ($groups as $group) {
            RefreshEntitlements::dispatch((string) $group);
        }
        $this->info('Sending the package again to '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
