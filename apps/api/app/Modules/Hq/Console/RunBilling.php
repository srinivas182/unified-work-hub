<?php

declare(strict_types=1);

namespace App\Modules\Hq\Console;

use App\Modules\Hq\Services\Billing\Billing;
use Illuminate\Console\Command;

final class RunBilling extends Command
{
    protected $signature = 'hq:billing';

    protected $description = 'Charge packages due today, retry failed charges, and move unpaid workspaces after the grace days';

    public function handle(Billing $billing): int
    {
        $c = $billing->runDue();
        $this->info("Charged {$c['charged']}, retried {$c['retried']}, ended {$c['ended']}.");

        return self::SUCCESS;
    }
}
