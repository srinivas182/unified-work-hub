<?php

declare(strict_types=1);

namespace App\Modules\Devices\Services;

use App\Modules\Targets\Contracts\TargetOverrides;

/** A client's support contract sets the time targets on their tickets (Sprint 28C). */
final readonly class ContractTargets implements TargetOverrides
{
    public function __construct(private ClientIt $it) {}

    public function minutesFor(string $jobId): ?array
    {
        return $this->it->contractMinutes($jobId);
    }
}
