<?php

declare(strict_types=1);

namespace App\Modules\Work\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A job moved to another company with its full history. Modules that keep
 * rows for the job (inbox, time targets, documents) move theirs too.
 */
final readonly class JobTransferred
{
    use Dispatchable;

    public function __construct(public string $groupId, public string $jobId, public string $fromCompanyId, public string $toCompanyId) {}
}
