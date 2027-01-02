<?php

declare(strict_types=1);

namespace App\Modules\Hq\Jobs;

use App\Modules\Hq\Services\Billing\Billing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Asks the payment provider again about a charge whose answer got lost (R1,
 * ADR-0167), so a slow bank never leads to a second charge.
 */
final class RecheckCharge implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Minutes before each check: 10 minutes, then half an hour, 1, 3, 8 and 12 hours (about a day in all). */
    public const DELAYS_MINUTES = [10, 30, 60, 180, 480, 720];

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public string $invoiceId, public string $reference, public int $try) {}

    public function handle(Billing $billing): void
    {
        $billing->recheck($this->invoiceId, $this->reference, $this->try);
    }
}
