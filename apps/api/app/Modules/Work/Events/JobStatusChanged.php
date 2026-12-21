<?php

declare(strict_types=1);

namespace App\Modules\Work\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A job moved to another status (published domain event). */
final readonly class JobStatusChanged
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $jobId,
        public string $from,
        public string $to,
        public string $category,
    ) {}
}
