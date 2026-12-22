<?php

declare(strict_types=1);

namespace App\Modules\Clients\Contracts;

/**
 * Implemented by modules that hold things about a client (the inbox holds
 * their emails and WhatsApps), so the client's page shows them on one
 * timeline. Register with the container tag {@see self::TAG}. Return only
 * what the signed-in person may see.
 */
interface ClientTimelineSource
{
    public const TAG = 'clients.timeline';

    /**
     * @param  list<string>  $emails  the client's and their contacts' addresses (lower case)
     * @param  list<string>  $phones  +27… numbers
     * @return list<array{kind: string, id: string, title: string, detail: string|null, at: string, status: string|null, company_id: string|null, link: string}>
     */
    public function forClient(string $clientId, array $emails, array $phones): array;
}
