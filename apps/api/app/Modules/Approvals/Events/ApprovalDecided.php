<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A request was approved, rejected or cancelled (published event). Modules that asked act on their own `source_id`. */
final readonly class ApprovalDecided
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $requestId,
        public string $status,
        public string $subjectType,
        public ?string $sourceModule,
        public ?string $sourceId,
        public ?string $jobId,
    ) {}
}
