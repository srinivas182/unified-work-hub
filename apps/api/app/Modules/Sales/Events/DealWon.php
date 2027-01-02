<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A deal was won (published event, R4: workflows can start from it). */
final readonly class DealWon
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $dealId,
        public string $name,
        public int $valueMinor,
    ) {}
}
