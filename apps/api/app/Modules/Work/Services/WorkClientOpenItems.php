<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Clients\Contracts\ClientOpenItems;
use App\Modules\Work\Models\Job;

/** A client with open jobs can't be archived. */
final readonly class WorkClientOpenItems implements ClientOpenItems
{
    public function openFor(string $clientId): ?string
    {
        $open = Job::query()->where('client_id', $clientId)->whereNull('archived_at')->whereIn('status_category', ['open', 'active'])->count();

        return $open === 0 ? null : $open.' open '.($open === 1 ? 'job' : 'jobs');
    }
}
