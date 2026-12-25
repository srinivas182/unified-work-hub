<?php

declare(strict_types=1);

namespace App\Modules\Developers;

/** Developers permissions (declared in module.json, ADR-0020, ADR-0128). */
final class Permissions
{
    /** Make and turn off API keys and webhooks for a company. */
    public const MANAGE = 'developers.api.manage';
}
