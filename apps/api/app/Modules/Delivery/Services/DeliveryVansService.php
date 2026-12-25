<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Services;

use App\Modules\Delivery\Contracts\DeliveryVans;
use App\Modules\Delivery\Models\FleetDue;
use App\Modules\Delivery\Models\Vehicle;

/** Delivery vans moving into Equipment (Sprint 41B, ADR-0116). */
final readonly class DeliveryVansService implements DeliveryVans
{
    public function toMove(string $companyId): array
    {
        return array_values(Vehicle::query()->where('company_id', $companyId)->whereNull('archived_at')->whereNull('moved_to_asset_id')->orderBy('registration')->get()
            ->map(fn (Vehicle $v): array => ['id' => $v->id, 'registration' => $v->registration, 'description' => $v->description, 'driver_id' => $v->driver_id,
                'disc_expires_on' => $v->disc_expires_on?->toDateString(), 'service_due_on' => $v->service_due_on?->toDateString(),
                'roadworthy_expires_on' => $v->roadworthy_expires_on?->toDateString()])->all());
    }

    public function moved(string $companyId, string $vanId, string $assetId): void
    {
        $v = Vehicle::query()->where('company_id', $companyId)->find($vanId);
        if ($v instanceof Vehicle) {
            $v->forceFill(['moved_to_asset_id' => $assetId, 'archived_at' => now()])->save();
            FleetDue::query()->where('item_id', $v->id)->delete();
        }
    }
}
