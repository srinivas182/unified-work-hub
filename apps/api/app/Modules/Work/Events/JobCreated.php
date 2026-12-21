<?php

declare(strict_types=1);

namespace App\Modules\Work\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A job was created (published domain event). */
final readonly class JobCreated
{
    use Dispatchable;

    public function __construct(public string $groupId, public string $companyId, public string $jobId, public ?string $ownerId) {}
}
