<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

/**
 * Someone created a workspace by signing up (Sprint 29B). Raised inside the
 * new workspace's context, in the same transaction, so listeners can store
 * what they need in their own tables.
 */
final readonly class WorkspaceSignedUp
{
    /** @param  'email'|'google'|'microsoft'|'demo'  $method */
    public function __construct(
        public string $groupId,
        public string $userId,
        public ?string $description,
        public ?string $phone,
        public string $method,
    ) {}
}
