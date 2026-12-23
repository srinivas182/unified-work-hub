<?php

declare(strict_types=1);

namespace App\Modules\Site\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A client approved a variation (Sprint 27B): the job's budget grows by its price. */
final class VariationApproved
{
    use Dispatchable;

    public function __construct(
        public readonly string $groupId,
        public readonly string $companyId,
        public readonly string $jobId,
        public readonly string $variationId,
        public readonly int $amountMinor,
    ) {}
}
