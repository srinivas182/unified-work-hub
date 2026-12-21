<?php

declare(strict_types=1);

namespace App\Modules\Work\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A job got a new owner (published domain event). */
final readonly class JobAssigned
{
    use Dispatchable;

    public function __construct(public string $groupId, public string $companyId, public string $jobId, public ?string $fromUserId, public ?string $toUserId) {}
}
