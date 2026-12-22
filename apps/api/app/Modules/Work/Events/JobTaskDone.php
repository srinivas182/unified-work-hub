<?php

declare(strict_types=1);

namespace App\Modules\Work\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A task inside a job was ticked off (a workflow waiting for it moves on). */
final readonly class JobTaskDone
{
    use Dispatchable;

    public function __construct(public string $groupId, public string $companyId, public string $jobId, public string $taskId) {}
}
