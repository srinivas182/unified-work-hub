<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** An expense claim was approved (published event, Sprint 43C): the books record the cost and what's owed to the person. */
final readonly class ExpenseApproved
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $claimId,
        public string $spentOn,
        public string $category,
        public int $totalMinor,
        public int $vatMinor,
        public string $memo,
        /** The usual account code in the books for this category, when the company hasn't set one. */
        public string $accountCode,
    ) {}
}
