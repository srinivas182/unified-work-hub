<?php

declare(strict_types=1);

namespace App\Modules\Work\Data;

use Illuminate\Support\Carbon;

/**
 * Fields for creating or changing a job. For updates, null means "leave as
 * is"; the *Set flags say whether a nullable field was given (to clear it).
 */
final readonly class JobInput
{
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
        public ?string $priority = null,
        public ?string $status = null,
        public ?string $jobTypeId = null,
        public bool $ownerSet = false,
        public ?string $ownerId = null,
        public bool $startsSet = false,
        public ?Carbon $startsAt = null,
        public bool $dueSet = false,
        public ?Carbon $dueAt = null,
        /** @var array<string, mixed>|null null = not given */
        public ?array $customFields = null,
        /** Sprint 21B: the client the job is for. */
        public bool $clientSet = false,
        public ?string $clientId = null,
    ) {}
}
