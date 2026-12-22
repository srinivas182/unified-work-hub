<?php

declare(strict_types=1);

namespace App\Modules\Clients\Contracts;

/** The group's shared client list, for other modules (published interface). */
interface ClientDirectory
{
    /** The client with this email address or cell number, if the group knows them. */
    /**
     * Names of these clients, keyed by id (Sprint 21C).
     *
     * @param  list<string>  $clientIds
     * @return array<string, string>
     */
    public function names(array $clientIds): array;

    /** The client exists in this workspace (Sprint 21B). */
    public function exists(string $clientId): bool;

    public function findByContact(?string $email, ?string $phone): ?ClientRef;

    /**
     * Adds the contact to the client list for a company (or adds the company
     * to an existing client with the same email or number). System use: the
     * caller has checked that the person may do this.
     */
    public function remember(string $name, ?string $email, ?string $phone, string $companyId): ClientRef;
}
