<?php

declare(strict_types=1);

namespace App\Modules\Staff\Contracts;

/** A staff record as other modules see it (Sprint 26A). */
final readonly class StaffRef
{
    public function __construct(
        public string $id,
        public string $companyId,
        public ?string $userId,
        public string $name,
        public string $jobTitle,
        public ?string $managerId,
        public string $employmentType,
        public string $startDate,
        public ?string $endDate,
        public ?string $department = null,
    ) {}
}
