<?php

declare(strict_types=1);

namespace App\Modules\Hq\Jobs;

use App\Modules\ControlPlane\Contracts\Customers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Adds paid AI credits in the customer's workspace (R2, ADR-0168), in the
 * background with retries; the workspace adds each invoice's credits once.
 */
final class PushAiCredits implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 6;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 300, 900];

    public function __construct(public string $groupId, public string $reference, public int $credits) {}

    public function handle(Customers $customers): void
    {
        $customers->pushAiCredits($this->groupId, $this->reference, $this->credits);
    }
}
