<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Events;

/** A company was added to a group (Sprint 57D). Dispatched after the transaction commits. */
final readonly class CompanyCreated
{
    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $slug,
        public string $name,
    ) {}
}
