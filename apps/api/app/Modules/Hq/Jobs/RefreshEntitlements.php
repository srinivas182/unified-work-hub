<?php

declare(strict_types=1);

namespace App\Modules\Hq\Jobs;

use App\Modules\Hq\Services\CustomerAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Pushes a customer's package and add-on modules to their workspace in the background (1 Jan 2027),
 * so adding or removing an add-on answers straight away instead of waiting on a call back to the
 * workspace that asked. Retried if the workspace's server is busy.
 */
final class RefreshEntitlements implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 120];

    public function __construct(public readonly string $groupId) {}

    public function handle(CustomerAccount $accounts): void
    {
        $accounts->refreshEntitlements($this->groupId);
    }
}
