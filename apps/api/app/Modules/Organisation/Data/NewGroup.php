<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Data;

/** What is needed to create a group with its first company. */
final readonly class NewGroup
{
    public function __construct(
        public string $groupName,
        public string $companyName,
        public ?string $preferredSlug = null,
        public ?string $referralCode = null,
    ) {}
}
