<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * A request signed in with a partner's API key (Sprint 45B, ADR-0128). Set as
 * the request attribute `uwh.api_key` by the API key guard; the `member`
 * middleware narrows the workspace to the key's company and checks the route
 * against the key's scopes. The key acts with the permissions of the person
 * who made it, never more.
 */
final readonly class ApiKeyCaller
{
    public const ATTRIBUTE = 'uwh.api_key';

    /**
     * @param  list<string>  $scopes
     */
    public function __construct(
        public string $id,
        public string $groupId,
        public string $companyId,
        public string $userId,
        public string $name,
        public array $scopes,
    ) {}
}
