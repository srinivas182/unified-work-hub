<?php

declare(strict_types=1);

namespace App\Modules\Sales\Contracts;

/** A deal as other modules see it (Sprint 22A). */
final readonly class DealRef
{
    public function __construct(
        public string $id,
        public string $companyId,
        public ?string $clientId,
        public string $title,
        public int $valueMinor,
        public string $currency,
    ) {}
}
