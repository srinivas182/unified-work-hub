<?php

declare(strict_types=1);

namespace App\Modules\Desk;

/** Service desk permissions (declared in module.json, ADR-0020). Seeing and working tickets uses the job permissions. */
final class Permissions
{
    /** Turn the service desk on for a company. */
    public const SETTINGS = 'desk.settings.manage';
}
