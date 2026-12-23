<?php

declare(strict_types=1);

namespace App\Modules\Site;

/** Permission names declared in module.json, as constants (Sprint 27B). */
final class Permissions
{
    public const VARIATIONS = 'site.variation.manage';

    public const LOG = 'site.log.write';

    public const CHECKLISTS = 'site.checklist.manage';
}
