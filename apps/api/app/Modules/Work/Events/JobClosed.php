<?php

declare(strict_types=1);

namespace App\Modules\Work\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A job reached a done or cancelled status (published domain event). */
final readonly class JobClosed
{
    use Dispatchable;

    public function __construct(public string $groupId, public string $companyId, public string $jobId, public string $category) {}
}
