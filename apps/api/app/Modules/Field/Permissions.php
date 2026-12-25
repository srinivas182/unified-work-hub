<?php

declare(strict_types=1);

namespace App\Modules\Field;

/** Field service permissions (declared in module.json, ADR-0020, ADR-0118). */
final class Permissions
{
    /** Plan visits: book them, give them to a technician, put a day in route order. */
    public const DISPATCH = 'field.visit.dispatch';

    /** Do your own visits: on the way, arrived, done. */
    public const WORK = 'field.visit.work';
}
