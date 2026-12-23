<?php

declare(strict_types=1);

namespace App\Modules\Delivery;

/** Permission names declared in module.json, as constants (Sprint 28B). */
final class Permissions
{
    public const DISPATCH = 'delivery.stops.dispatch';

    public const DRIVE = 'delivery.stops.drive';
}
