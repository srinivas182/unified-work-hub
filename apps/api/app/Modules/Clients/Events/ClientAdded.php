<?php

declare(strict_types=1);

namespace App\Modules\Clients\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A new client was added (published event, R4: workflows can start from it). */
final readonly class ClientAdded
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public ?string $companyId,
        public string $clientId,
        public string $name,
    ) {}
}
