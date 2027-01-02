<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Jobs\CheckWaitingPayments;
use App\Modules\Billing\Models\PaymentCheck;
use Illuminate\Console\Command;

/** Runs by itself every 10 minutes: wakes workspaces with online payments still waiting for the provider's answer. */
final class CheckWaitingPaymentsCommand extends Command
{
    protected $signature = 'billing:check-payments';

    protected $description = 'Ask payment providers about online payments they never told us about';

    public function handle(): int
    {
        $groups = PaymentCheck::query()->where('check_at', '<=', now())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            CheckWaitingPayments::dispatch((string) $groupId);
        }
        $this->info('Checking waiting payments for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
