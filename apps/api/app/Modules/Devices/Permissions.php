<?php

declare(strict_types=1);

namespace App\Modules\Devices;

/** Permission names declared in module.json, as constants (Sprint 28C). */
final class Permissions
{
    public const DEVICES = 'devices.device.manage';

    public const CONTRACTS = 'devices.contract.manage';
}
