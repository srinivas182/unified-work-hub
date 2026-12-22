<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Contracts;

/** Starter workflows for other modules (e.g. setup from a description). Published interface. */
interface WorkflowStarters
{
    /** @return list<array{key: string, name: string, description: string}> */
    public function starters(): array;

    /**
     * Makes a draft workflow from a starter for a company. It stays off until
     * someone tests it and switches it on (ADR-0028). The signed-in person must
     * be allowed to manage workflows there.
     *
     * @return array{id: string, name: string}
     */
    public function draftFromStarter(string $companyId, string $key): array;
}
