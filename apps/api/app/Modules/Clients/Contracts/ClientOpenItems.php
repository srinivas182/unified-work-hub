<?php

declare(strict_types=1);

namespace App\Modules\Clients\Contracts;

/**
 * Implemented by modules that hold open work for a client (unpaid invoices,
 * open jobs), so a client can't be archived while something is still open.
 * Register with the container tag {@see self::TAG}. Called across the whole
 * workspace, not just what the signed-in person can see.
 */
interface ClientOpenItems
{
    public const TAG = 'clients.open-items';

    /** What's still open for this client in plain words ("2 unpaid invoices"), or null. */
    public function openFor(string $clientId): ?string;
}
