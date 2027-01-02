<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Jobs\ReportUsage;
use App\Modules\Organisation\Contracts\Organisations;
use Illuminate\Console\Command;

/**
 * Tells HQ every workspace's seat count once a day (2 Jan 2027). Before, a workspace only reported
 * when someone joined or left, so a quiet one showed as "not reporting" in HQ after a day.
 */
final class ReportAllUsage extends Command
{
    protected $signature = 'identity:report-usage';

    protected $description = 'Send every workspace’s seat count to HQ';

    public function handle(Organisations $organisations): int
    {
        $groups = $organisations->groupIdsOnThisServer();
        foreach ($groups as $groupId) {
            ReportUsage::dispatch($groupId);
        }
        $this->info('Queued '.count($groups).' seat reports.');

        return self::SUCCESS;
    }
}
