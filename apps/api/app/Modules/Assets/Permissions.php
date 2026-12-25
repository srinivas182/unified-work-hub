<?php

declare(strict_types=1);

namespace App\Modules\Assets;

/** Assets permissions (declared in module.json, ADR-0020, ADR-0115). */
final class Permissions
{
    /** See the company's equipment and vehicles. */
    public const VIEW = 'assets.asset.view';

    /** Report a fault, add a reading or log a trip on equipment you use. */
    public const REPORT = 'assets.fault.report';

    /** Add and change equipment and vehicles. */
    public const MANAGE = 'assets.asset.manage';

    /** Set up maintenance plans and record services and repairs. */
    public const MAINTAIN = 'assets.maintenance.manage';
}
