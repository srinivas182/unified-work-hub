<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Events;

/** A new group (tenant) exists in this cell. Dispatched after the transaction commits. */
final readonly class GroupCreated
{
    public function __construct(
        public string $groupId,
        public string $slug,
        public string $primaryHost,
    ) {}
}
