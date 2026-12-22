<?php

declare(strict_types=1);

namespace App\Modules\Targets\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A job went over its time target (published event); `level` counts escalation steps sent. */
final readonly class TimeTargetMissed
{
    use Dispatchable;

    public function __construct(public string $groupId, public string $companyId, public string $jobId, public string $kind, public int $level) {}
}
