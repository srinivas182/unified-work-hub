<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

/**
 * Published for modules that use a connection a company made on the
 * Integrations page (payment links in Sprint 22, for example). A company's
 * own connection wins over the group's.
 */
interface IntegrationConnections
{
    /**
     * The keys and settings for a provider, for a company (or the group).
     * Null when it isn't connected or its last test failed.
     *
     * @return array{id: string, provider: string, mode: string, credentials: array<string, string>, settings: array<string, mixed>}|null
     */
    public function for(?string $companyId, string $provider): ?array;

    /**
     * Connected providers in a category (e.g. `payments`) for a company,
     * including the group's.
     *
     * @return list<string>
     */
    public function connectedIn(?string $companyId, string $category): array;
}
