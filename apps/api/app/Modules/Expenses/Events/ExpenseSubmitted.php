<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Someone claimed an expense (published event, R4: workflows can start from it). */
final readonly class ExpenseSubmitted
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $claimId,
        public int $totalMinor,
        public string $category,
        public string $person,
    ) {}
}
