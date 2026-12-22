<?php

declare(strict_types=1);

namespace App\Modules\Clients\Contracts;

/** A client as other modules see it. */
final readonly class ClientRef
{
    /** @param list<string> $companyIds */
    public function __construct(public string $id, public string $name, public ?string $homeCompanyId, public array $companyIds) {}
}
