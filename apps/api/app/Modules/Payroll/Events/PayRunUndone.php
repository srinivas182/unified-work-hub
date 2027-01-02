<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A finalised pay run was undone and is a draft again (Batch C, ADR-0171):
 * the books reverse the entry posted for `postingRef`.
 */
final readonly class PayRunUndone
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $runId,
        public string $label,
        public string $postingRef,
        public string $reason,
    ) {}
}
