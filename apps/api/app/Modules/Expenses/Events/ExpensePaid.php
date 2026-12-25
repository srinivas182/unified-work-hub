<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** An approved expense claim was paid back to the person (published event, Sprint 43C). */
final readonly class ExpensePaid
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $claimId,
        public string $paidOn,
        public int $totalMinor,
        public string $memo,
    ) {}
}
