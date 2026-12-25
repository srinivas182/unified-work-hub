<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Contracts;

/**
 * Delivery vans moving into Equipment (published interface, Sprint 41B,
 * ADR-0116). The caller checks its own permission to add vehicles.
 */
interface DeliveryVans
{
    /**
     * The company's delivery vans not yet moved.
     *
     * @return list<array{id: string, registration: string, description: string|null, driver_id: string|null, disc_expires_on: string|null, service_due_on: string|null, roadworthy_expires_on: string|null}>
     */
    public function toMove(string $companyId): array;

    /** Marks a van as moved (archived here, with where it went); its reminders stop here. */
    public function moved(string $companyId, string $vanId, string $assetId): void;
}
