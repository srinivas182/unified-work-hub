<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

/** What a web address points at in this cell: a group, and the company when it is a company's own address. */
final readonly class HostTarget
{
    public function __construct(
        public string $groupId,
        public ?string $companyId = null,
    ) {}
}
